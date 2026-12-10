/*
 * Compiles the TypeScript sources 1:1 into Resources/Public/JavaScript with tsc, without a bundler.
 * "--check" only type checks. Without any source file both steps succeed without output, which tsc alone
 * refuses.
 */
import { execFileSync } from 'node:child_process';
import { readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const sources = 'Sources/TypeScript';
const output = '../Resources/Public/JavaScript';
const header = `/*
 * This file is part of the package calien/solr-chatbot.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */
`;

const hasSources = (directory) => readdirSync(directory, { withFileTypes: true }).some(
  (entry) => entry.isDirectory() ? hasSources(join(directory, entry.name)) : entry.name.endsWith('.ts')
);

const addHeader = (directory) => {
  for (const entry of readdirSync(directory, { withFileTypes: true })) {
    const path = join(directory, entry.name);
    if (entry.isDirectory()) {
      addHeader(path);
    } else if (entry.name.endsWith('.js')) {
      writeFileSync(path, header + readFileSync(path, 'utf8'));
    }
  }
};

const checkOnly = process.argv.includes('--check');
if (!checkOnly) {
  rmSync(output, { recursive: true, force: true });
}
if (hasSources(sources)) {
  execFileSync('node_modules/.bin/tsc', ['--project', 'tsconfig.json', ...(checkOnly ? ['--noEmit'] : [])], { stdio: 'inherit' });
  if (!checkOnly) {
    addHeader(output);
  }
}
