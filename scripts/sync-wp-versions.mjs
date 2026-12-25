#!/usr/bin/env node
import { existsSync, readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';

const checkOnly = process.argv.includes('--check');
const workspaceRoots = ['plugins', 'themes'];
let drifted = 0;

for (const group of workspaceRoots) {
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
    if (!pkg.wp || !pkg.wp.mainFile || !pkg.version) {
      continue;
    }

    const mainFilePath = join(pkgDir, pkg.wp.mainFile);
    const constFilePath = join(pkgDir, pkg.wp.constFile || pkg.wp.mainFile);
    const version = pkg.version;

    // 1. Sync header `Version: X.Y.Z`
    const mainRaw = readFileSync(mainFilePath, 'utf8');
    const headerRegex = /^( \* Version:\s+|Version:\s+)[0-9A-Za-z._-]+$/m;
    if (!headerRegex.test(mainRaw)) {
      console.error(`[sync-wp-versions] Could not find Version header in ${mainFilePath}`);
      process.exit(1);
    }
    const mainNext = mainRaw.replace(headerRegex, `$1${version}`);
    if (mainNext !== mainRaw) {
      if (checkOnly) {
        console.error(`[sync-wp-versions] Version header out of sync in ${mainFilePath} (expected ${version}).`);
        drifted += 1;
      } else {
        writeFileSync(mainFilePath, mainNext, 'utf8');
        console.log(`[sync-wp-versions] Updated header in ${pkg.wp.mainFile} -> ${version}`);
      }
    }

    // 2. Sync PHP version constant `define( 'CONST', 'X.Y.Z' );`
    if (pkg.wp.versionConst) {
      const constRaw = readFileSync(constFilePath, 'utf8');
      const constRegex = new RegExp(`(define\\(\\s*'${pkg.wp.versionConst}'\\s*,\\s*')[^']+('\\s*\\);)`);
      if (!constRegex.test(constRaw)) {
        console.error(`[sync-wp-versions] Could not find ${pkg.wp.versionConst} in ${constFilePath}`);
        process.exit(1);
      }
      const constNext = constRaw.replace(constRegex, `$1${version}$2`);
      if (constNext !== constRaw) {
        if (checkOnly) {
          console.error(`[sync-wp-versions] ${pkg.wp.versionConst} out of sync in ${constFilePath} (expected ${version}).`);
          drifted += 1;
        } else {
          writeFileSync(constFilePath, constNext, 'utf8');
          console.log(`[sync-wp-versions] Updated ${pkg.wp.versionConst} -> ${version}`);
        }
      }
    }
  }
}

if (checkOnly && drifted > 0) {
  console.error(`[sync-wp-versions] Found ${drifted} out-of-sync version reference(s). Run \`npm run sync-versions\`.`);
  process.exit(1);
}

console.log('[sync-wp-versions] All WordPress plugin/theme versions are in sync.');
