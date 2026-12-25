#!/usr/bin/env node
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { spawnSync } from 'node:child_process';

const targetArg = process.argv[2];
if (!targetArg) {
  console.error('Usage: node scripts/lint-php.mjs <package-dir>');
  process.exit(1);
}

const rootDir = resolve(targetArg);
const files = [];

function walk(dir) {
  for (const entry of readdirSync(dir)) {
    if (entry === 'node_modules' || entry === '.git' || entry === 'dist') {
      continue;
    }
    const full = join(dir, entry);
    const stat = statSync(full);
    if (stat.isDirectory()) {
      walk(full);
    } else {
      files.push(full);
    }
  }
}

walk(rootDir);

const phpCheck = spawnSync('php', ['-v'], { encoding: 'utf8' });
const hasPhp = phpCheck.status === 0;
let errors = 0;

if (!hasPhp) {
  console.warn('[lint-php] php binary not found locally; skipping `php -l` (runs in CI) and running static checks.');
}

for (const file of files) {
  if (file.endsWith('.php')) {
    const content = readFileSync(file, 'utf8');
    if (!content.includes("defined( 'ABSPATH' ) || exit;")) {
      console.error(`[lint-php] Missing ABSPATH guard: ${file}`);
      errors += 1;
    }
    if (hasPhp) {
      const res = spawnSync('php', ['-l', file], { encoding: 'utf8' });
      if (res.status !== 0) {
        console.error(`[lint-php] Syntax error in ${file}:\n${res.stdout}${res.stderr}`);
        errors += 1;
      }
    }
  } else if (file.endsWith('.js') || file.endsWith('.css')) {
    const content = readFileSync(file, 'utf8');
    const opens = (content.match(/\{/g) || []).length;
    const closes = (content.match(/\}/g) || []).length;
    if (opens !== closes) {
      console.error(`[lint-php] Unbalanced braces in ${file}: ${opens} open vs ${closes} close`);
      errors += 1;
    }
  }
}

if (errors > 0) {
  console.error(`[lint-php] Failed with ${errors} error(s).`);
  process.exit(1);
}

console.log(`[lint-php] Passed (${files.filter((f) => f.endsWith('.php')).length} PHP files checked in ${targetArg}).`);
