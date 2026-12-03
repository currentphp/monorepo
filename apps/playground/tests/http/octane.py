#!/usr/bin/env python3
"""Prepare and check a disposable playground with real Octane workers.

The check always runs sequential requests in one worker. With --workers above
one it also sends concurrent requests from guests and two users across several
workers, and requires every response to equal its sequential baseline.
"""
from pathlib import Path
from concurrent.futures import ThreadPoolExecutor
import argparse
import itertools
import json
import os
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.request

repo = Path(__file__).resolve().parents[4]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('action', choices=['prepare', 'check'])
parser.add_argument('directory', type=Path, help='dedicated, initially empty fixture directory')
parser.add_argument('--server', choices=['roadrunner', 'frankenphp'], default='roadrunner')
parser.add_argument('--workers', type=int, default=1, help='Octane workers; above 1 adds the concurrent check')
parser.add_argument('--requests', type=int, default=400, help='concurrent requests to send')
parser.add_argument('--concurrency', type=int, default=16, help='requests in flight at once')
args = parser.parse_args()
if args.workers < 1 or args.requests < 1 or args.concurrency < 1:
    parser.error('--workers, --requests, and --concurrency must be positive')
sandbox = args.directory.resolve()
app = sandbox / 'apps/playground'
marker = sandbox / '.current-octane-fixture'
env = {
    **os.environ,
    'COMPOSER_HOME': str(sandbox / 'composer-home'),
    'COMPOSER_CACHE_DIR': str(sandbox / 'composer-cache'),
    'APP_ENV': 'testing',
    'APP_KEY': 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=',
    'APP_CONFIG_CACHE': str(sandbox / 'config-cache.php'),
    'APP_ROUTES_CACHE': str(sandbox / 'routes-cache.php'),
    'APP_SERVICES_CACHE': str(sandbox / 'services-cache.php'),
    'APP_PACKAGES_CACHE': str(sandbox / 'packages-cache.php'),
    'DB_CONNECTION': 'sqlite',
    'DB_DATABASE': ':memory:',
    'DB_URL': '',
    'CACHE_STORE': 'array',
    'SESSION_DRIVER': 'array',
    'QUEUE_CONNECTION': 'sync',
}


def run(*command):
    subprocess.run(command, cwd=app, env=env, check=True)


def free_port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]


def get_json(url, headers=None):
    return fetch(url, headers)[0]


def fetch(url, headers=None):
    """Return the JSON body and the worker identity header of one request."""
    request = urllib.request.Request(url, headers=headers or {})
    try:
        with urllib.request.urlopen(request, timeout=10) as response:
            return json.load(response), response.headers.get('X-Current-Worker')
    except urllib.error.HTTPError as error:
        body = error.read().decode('utf-8', errors='replace')
        raise RuntimeError(f'{url} returned HTTP {error.code}: {body[:2000]}') from error


# Pages, explicit readers, and subjects of both projects; the playground's
# default demo user (1) and two probe users set for single requests.
PATHS = [
    '/projects?view=json', '/projects/42?view=json', '/projects/77?view=json',
    '/projects/42/edit?view=json', '/projects/42/tasks/1?view=json', '/projects/77/tasks/4?view=json',
    '/api/projects/42/experience', '/api/projects/77/experience',
]
USERS = [None, 101, 202]


def concurrent_check(base, token):
    def headers(user):
        return {} if user is None else {'X-Current-Probe-User': str(user), 'X-Current-Probe-Token': token}

    cases = list(itertools.product(PATHS, USERS))
    baseline = {case: fetch(base + case[0], headers(case[1]))[0] for case in cases}
    if len({json.dumps(body, sort_keys=True) for body in baseline.values()}) < len(PATHS):
        raise AssertionError('Baselines do not distinguish the requested pages')
    users = {body.get('userId') for body in baseline.values()}
    if users != {1, 101, 202}:
        raise AssertionError(f'The probe users were not applied: {sorted(map(str, users))}')

    plan = [cases[index % len(cases)] for index in range(args.requests)]
    secrets.SystemRandom().shuffle(plan)

    def send(case):
        started = time.monotonic()
        body, worker = fetch(base + case[0], headers(case[1]))
        return case, body, worker, started, time.monotonic()

    with ThreadPoolExecutor(max_workers=args.concurrency) as pool:
        results = list(pool.map(send, plan))

    mismatches = [(case, body) for case, body, *_ in results if body != baseline[case]]
    workers = {worker for _, _, worker, _, _ in results}
    events = sorted([(start, 1) for *_, start, _ in results] + [(end, -1) for *_, end in results])
    in_flight = peak = 0
    for _, step in events:
        in_flight += step
        peak = max(peak, in_flight)
    if mismatches:
        case, body = mismatches[0]
        raise AssertionError(f'{len(mismatches)} of {len(results)} responses differed from their baseline; '
                             f'first {case}: {json.dumps(body)[:1500]}')
    if None in workers or len(workers) < 2:
        raise AssertionError(f'Expected responses from several workers, got {sorted(map(str, workers))}')
    if peak < 2:
        raise AssertionError('Requests never overlapped')
    print(f'Octane ({args.server}): {len(results)} concurrent requests across {len(cases)} page/user cases '
          f'matched their baselines; {len(workers)} workers served them; up to {peak} in flight')


if args.action == 'prepare':
    if not sandbox.is_dir() or any(sandbox.iterdir()):
        raise SystemExit('Prepare requires an existing, empty fixture directory.')
    subprocess.run(['git', 'status', '--short'], cwd=repo, check=True, stdout=subprocess.DEVNULL)
    tracked = subprocess.check_output(
        ['git', 'ls-files', '-z', '--', 'apps/playground', 'packages/current'], cwd=repo,
    )
    for raw in tracked.split(b'\0'):
        if not raw:
            continue
        relative = Path(os.fsdecode(raw))
        source = repo / relative
        if source.is_symlink() or not source.is_file():
            raise RuntimeError(f'Cannot copy tracked fixture input: {source}')
        destination = sandbox / relative
        destination.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(source, destination)
    run(
        'composer', 'require', '--dev', 'laravel/octane:^2.26',
        'spiral/roadrunner-cli:^2.7', 'spiral/roadrunner-http:^4.2',
        '--with-all-dependencies', '--minimal-changes', '--no-interaction',
        '--no-plugins', '--no-scripts', '--no-progress',
    )
    run('vendor/bin/rr', 'get-binary', '--no-interaction')
    token = secrets.token_hex(16)
    # Test-only: name the worker on every response, and replace the playground's
    # demo user for one request when the fixture's token accompanies the header.
    probe = app / 'app/Http/Middleware/CurrentOctaneProbe.php'
    probe.write_text(f"""<?php

declare(strict_types=1);

namespace App\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;
use Illuminate\\Auth\\GenericUser;
use Illuminate\\Support\\Facades\\Auth;

final class CurrentOctaneProbe
{{
    public function handle(Request $request, Closure $next): mixed
    {{
        $user = $request->header('X-Current-Probe-User');
        if ($user !== null && hash_equals('{token}', (string) $request->header('X-Current-Probe-Token'))) {{
            Auth::guard()->setUser(new GenericUser(['id' => (int) $user, 'name' => 'Probe '.$user]));
        }}
        $response = $next($request);
        // Created once per worker: FrankenPHP workers are threads sharing one PID.
        static $worker = null;
        $worker ??= getmypid().'-'.bin2hex(random_bytes(6));
        $response->headers->set('X-Current-Worker', $worker);

        return $response;
    }}
}}
""")
    with (app / 'routes/web.php').open('a') as routes:
        routes.write(f"\nRoute::get('/_current-worker-{token}', fn () => response()->json(['pid' => getmypid()]));\n")
        routes.write("app('router')->pushMiddlewareToGroup('web', App\\Http\\Middleware\\CurrentOctaneProbe::class);\n")
    run('php', 'artisan', 'package:discover', '--no-interaction')
    run('php', 'artisan', 'octane:install', '--server=roadrunner', '--no-interaction')
    run('php', 'artisan', 'octane:install', '--server=frankenphp', '--no-interaction')
    marker.write_text(token)
    print(f'Prepared isolated Octane fixture: {sandbox}')
else:
    binary = app / ('rr' if args.server == 'roadrunner' else 'frankenphp')
    if not marker.is_file() or not (app / 'vendor/autoload.php').is_file() or not binary.is_file():
        raise SystemExit('Fixture is not prepared; run the prepare action in an empty directory first.')
    token = marker.read_text()
    if len(token) != 32 or any(character not in '0123456789abcdef' for character in token):
        raise SystemExit('Fixture marker is invalid; prepare a new fixture.')
    with tempfile.TemporaryDirectory(prefix='run-', dir=sandbox) as temporary:
        runtime = Path(temporary)
        database = runtime / 'test.sqlite'
        database.touch()
        env['DB_DATABASE'] = str(database)
        run('php', 'artisan', 'migrate', '--force', '--no-interaction')
        port = free_port()
        rpc_port = free_port()
        while rpc_port == port:
            rpc_port = free_port()
        base = f'http://127.0.0.1:{port}'
        log_path = runtime / 'octane.log'
        with log_path.open('w+') as log:
            control = [f'--rpc-port={rpc_port}'] if args.server == 'roadrunner' else [f'--admin-port={rpc_port}']
            server = subprocess.Popen(
                ['php', 'artisan', 'octane:start', f'--server={args.server}', '--host=127.0.0.1',
                 f'--port={port}', *control, f'--workers={args.workers}', '--no-interaction'],
                cwd=app, env=env, stdout=log, stderr=subprocess.STDOUT,
            )
            try:
                for _ in range(100):
                    if server.poll() is not None:
                        raise RuntimeError('Octane exited before accepting requests')
                    try:
                        worker = get_json(f'{base}/_current-worker-{token}')['pid']
                        break
                    except urllib.error.URLError:
                        time.sleep(0.1)
                else:
                    raise RuntimeError('Octane did not start')

                # The sequential phase needs one worker to compare PIDs.
                sequential = args.workers == 1
                for identifier, title in [('42', 'Project Apollo'), ('77', 'Project Artemis'), ('42', 'Project Apollo')]:
                    result = get_json(f'{base}/projects/{identifier}?view=json')
                    if result['pageId'] != 'projects.show' or result['subjectId'] != identifier or result['title'] != title:
                        raise AssertionError(f'Unexpected Current response: {result}')
                    if sequential and get_json(f'{base}/_current-worker-{token}')['pid'] != worker:
                        raise AssertionError('The Octane worker restarted during the test')
                if sequential:
                    print(f'Octane ({args.server}): 3 sequential requests passed in one worker')
                else:
                    concurrent_check(base, token)
                run('composer', 'show', 'laravel/octane', '--no-plugins')
                run(f'./{binary.name}', '--version')
            except Exception:
                log.flush()
                print(log_path.read_text(), file=sys.stderr)
                raise
            finally:
                if server.poll() is None:
                    stopped = subprocess.run(
                        ['php', 'artisan', 'octane:stop', '--no-interaction'],
                        cwd=app, env=env, check=False,
                    )
                    if stopped.returncode != 0 and server.poll() is None:
                        server.terminate()
                    try:
                        server.wait(timeout=10)
                    except subprocess.TimeoutExpired:
                        server.kill()
                        server.wait()
                        raise RuntimeError('Octane did not stop gracefully')
