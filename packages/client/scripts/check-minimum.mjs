import { cpSync, existsSync, mkdtempSync, mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { createRequire } from 'node:module';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const require = createRequire(import.meta.url);
const directory = mkdtempSync(path.join(tmpdir(), 'current-minimum-'));
const npm = process.platform === 'win32' ? 'npm.cmd' : 'npm';

function run(command, args, cwd) {
    const result = spawnSync(command, args, { cwd, encoding: 'utf8' });
    if (result.error || result.status !== 0) {
        throw new Error(`${command} ${args.join(' ')} failed:\n${result.error?.message ?? ''}${result.stdout ?? ''}${result.stderr ?? ''}`);
    }
    return result.stdout;
}

function files(directory) {
    return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const name = path.join(directory, entry.name);
        return entry.isDirectory() ? files(name) : [name];
    });
}

try {
    const development = require.resolve('typescript/bin/tsc');
    const minimum = require.resolve('typescript-minimum/bin/tsc');
    const version = JSON.parse(readFileSync(require.resolve('typescript-minimum/package.json'), 'utf8')).version;
    const build = path.join(directory, 'package');
    const consumer = path.join(directory, 'consumer');
    mkdirSync(build);
    mkdirSync(consumer);
    cpSync(path.join(root, 'package.json'), path.join(build, 'package.json'));
    run(process.execPath, [development, '--project', path.join(root, 'tsconfig.build.json'), '--outDir', path.join(build, 'dist')], root);
    const manifest = JSON.parse(run(npm, ['pack', '--ignore-scripts', '--json', '--pack-destination', directory, '--cache', path.join(directory, 'npm-cache')], build));
    writeFileSync(path.join(consumer, 'package.json'), JSON.stringify({ private: true, type: 'module' }));
    run(npm, ['install', path.join(directory, manifest[0].filename), '--offline', '--ignore-scripts', '--package-lock=false', '--no-audit', '--no-fund', '--cache', path.join(directory, 'npm-cache')], consumer);
    cpSync(path.join(root, 'tests/types'), path.join(consumer, 'tests'), { recursive: true });
    for (const file of files(path.join(consumer, 'tests'))) {
        if (!file.endsWith('.ts')) continue;
        const source = readFileSync(file, 'utf8')
            .replace(/(['"])(?:\.\.\/)+src\/index\1/g, "'@currentphp/client'")
            .replace(/(from\s+|import\s*\(\s*|import\s+)(['"])(\.[^'"]+)\2/g, (match, prefix, quote, name) =>
                `${prefix}${quote}${name.endsWith('.js') ? name : `${name}.js`}${quote}`);
        writeFileSync(file, source);
    }
    if (!existsSync(path.join(consumer, 'tests/generated/case-7.ts'))) {
        throw new Error('Missing PHP-generated cases: run composer test:types from the monorepo.');
    }
    for (const moduleResolution of ['Bundler', 'NodeNext']) {
        for (const noUncheckedIndexedAccess of [false, true]) {
            writeFileSync(path.join(consumer, 'tsconfig.json'), JSON.stringify({
                compilerOptions: {
                    strict: true,
                    noEmit: true,
                    skipLibCheck: false,
                    exactOptionalPropertyTypes: true,
                    types: [],
                    target: 'ES2022',
                    module: moduleResolution === 'Bundler' ? 'ESNext' : 'NodeNext',
                    moduleResolution,
                    noUncheckedIndexedAccess,
                },
                include: ['tests/**/*.ts'],
            }));
            run(process.execPath, [minimum, '--project', path.join(consumer, 'tsconfig.json'), '--pretty', 'false'], consumer);
        }
    }
    console.log(`TypeScript ${version}: packed consumer passed Bundler/NodeNext with both index-check modes.`);
} finally {
    rmSync(directory, { recursive: true, force: true });
}
