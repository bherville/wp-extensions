#!/usr/bin/env node
import { existsSync, mkdirSync, readFileSync, rmSync } from 'node:fs';
import { basename, dirname, join, resolve } from 'node:path';
import { spawnSync } from 'node:child_process';

const targetArg = process.argv[2];
if (!targetArg) {
  console.error('Usage: node scripts/package-wp.mjs <package-dir>');
  process.exit(1);
}

const pkgDir = resolve(targetArg);
const pkgJson = JSON.parse(readFileSync(join(pkgDir, 'package.json'), 'utf8'));
const slug = pkgJson.name || basename(pkgDir);
const parentDir = dirname(pkgDir);
const distDir = resolve('dist');
const outZip = join(distDir, `${slug}.zip`);

mkdirSync(distDir, { recursive: true });
if (existsSync(outZip)) {
  rmSync(outZip);
}

const excludes = [
  `${slug}/package.json`,
  `${slug}/project.json`,
  `${slug}/CHANGELOG.md`,
  `${slug}/node_modules/*`,
  `${slug}/.DS_Store`,
  `${slug}/*/.DS_Store`,
  '*.DS_Store',
  '__MACOSX/*',
];

const zipArgs = ['-r', outZip, slug];
for (const pattern of excludes) {
  zipArgs.push('-x', pattern);
}

const res = spawnSync('zip', zipArgs, { cwd: parentDir, stdio: 'inherit' });
if (res.status !== 0) {
  console.error(`[package-wp] Failed to create ${outZip}`);
  process.exit(res.status || 1);
}

const check = spawnSync('unzip', ['-Z1', outZip], { encoding: 'utf8' });
if (check.status !== 0) {
  console.error(`[package-wp] Failed to inspect ${outZip}`);
  process.exit(1);
}

const entries = check.stdout.trim().split('\n').filter(Boolean);
const badEntries = entries.filter(
  (entry) =>
    !entry.startsWith(`${slug}/`) ||
    entry.endsWith('/package.json') ||
    entry.endsWith('/project.json') ||
    entry.endsWith('/CHANGELOG.md') ||
    entry.includes('.DS_Store')
);

if (badEntries.length > 0) {
  console.error(`[package-wp] Unexpected entries in ${outZip}:\n${badEntries.join('\n')}`);
  process.exit(1);
}

console.log(`[package-wp] Created ${outZip} (${entries.length} entries).`);
