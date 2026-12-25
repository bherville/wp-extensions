#!/usr/bin/env node
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { spawnSync } from 'node:child_process';

function run(cmd, args, opts = {}) {
  const res = spawnSync(cmd, args, { encoding: 'utf8', stdio: opts.stdio || 'pipe', ...opts });
  if (res.status !== 0 && !opts.allowFail) {
    throw new Error(`Command failed: ${cmd} ${args.join(' ')}\n${res.stdout || ''}${res.stderr || ''}`);
  }
  return res;
}

function extractChangelogNotes(changelogPath, version) {
  if (!existsSync(changelogPath)) {
    return `Release ${version}`;
  }
  const md = readFileSync(changelogPath, 'utf8');
  const escaped = version.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const regex = new RegExp(`^##\\s+${escaped}\\s*$([\\s\\S]*?)(?=^##\\s+|$(?![\\r\\n]))`, 'm');
  const match = md.match(regex);
  return match ? match[1].trim() : `Release ${version}`;
}

function tagExistsRemotely(tag) {
  const res = run('git', ['ls-remote', '--tags', 'origin', `refs/tags/${tag}`], { allowFail: true });
  return res.status === 0 && res.stdout.trim().length > 0;
}

const repoSlug = process.env.GITHUB_REPOSITORY || 'bherville/wp-extensions';
const groups = ['plugins', 'themes'];
let published = 0;

for (const group of groups) {
  const groupDir = resolve(group);
  if (!existsSync(groupDir)) {
    continue;
  }

  for (const entry of readdirSync(groupDir)) {
    const pkgDir = join(groupDir, entry);
    const pkgJsonPath = join(pkgDir, 'package.json');
    if (!statSync(pkgDir).isDirectory() || !existsSync(pkgJsonPath)) {
      continue;
    }

    const pkg = JSON.parse(readFileSync(pkgJsonPath, 'utf8'));
    if (!pkg.wp || !pkg.name || !pkg.version) {
      continue;
    }

    const tag = `${pkg.name}@${pkg.version}`;
    if (tagExistsRemotely(tag)) {
      console.log(`[publish-releases] Skipping ${tag} (tag already exists on origin).`);
      continue;
    }

    console.log(`[publish-releases] Packaging ${tag}...`);
    run('npx', ['nx', 'run', pkg.name, '--target=package'], { stdio: 'inherit' });

    const zipPath = resolve('dist', `${pkg.name}.zip`);
    if (!existsSync(zipPath)) {
      throw new Error(`Expected package artifact missing: ${zipPath}`);
    }

    const notes = extractChangelogNotes(join(pkgDir, 'CHANGELOG.md'), pkg.version);

    // Ensure local tag exists and points to HEAD, then push.
    const localTag = run('git', ['tag', '-l', tag], { allowFail: true });
    if (!localTag.stdout.trim()) {
      run('git', ['tag', '-a', tag, '-m', `${pkg.name} v${pkg.version}`], { stdio: 'inherit' });
    }
    run('git', ['push', 'origin', tag], { stdio: 'inherit' });

    console.log(`[publish-releases] Creating GitHub Release ${tag}...`);
    run(
      'gh',
      [
        'release',
        'create',
        tag,
        zipPath,
        '--repo',
        repoSlug,
        '--title',
        `${pkg.name} v${pkg.version}`,
        '--notes',
        notes || `${pkg.name} v${pkg.version}`,
      ],
      { stdio: 'inherit' }
    );

    console.log(`New tag: ${tag}`);
    published += 1;
  }
}

console.log(`[publish-releases] Done. Published ${published} new release(s).`);
