import { test } from 'node:test';
import assert from 'node:assert/strict';
import { NdjsonParser } from '../../Sources/TypeScript/ChatbotClient.js';

test('every complete line becomes one object', () => {
  const parser = new NdjsonParser();

  assert.deepEqual(parser.push('{"type":"token","text":"a"}\n{"type":"done"}\n'), [
    { type: 'token', text: 'a' },
    { type: 'done' },
  ]);
  assert.deepEqual(parser.end(), []);
});

test('a line split across pushes becomes one object once it is complete', () => {
  const parser = new NdjsonParser();

  assert.deepEqual(parser.push('{"type":"tok'), []);
  assert.deepEqual(parser.push('en","text":"Th'), []);
  assert.deepEqual(parser.push('ree"}\n{"type"'), [{ type: 'token', text: 'Three' }]);
  assert.deepEqual(parser.push(':"done"}\n'), [{ type: 'done' }]);
});

test('empty lines and carriage returns are skipped', () => {
  const parser = new NdjsonParser();

  assert.deepEqual(parser.push('\n{"type":"done"}\r\n\r\n'), [{ type: 'done' }]);
});

test('a last line without line break is returned at the end', () => {
  const parser = new NdjsonParser();

  assert.deepEqual(parser.push('{"type":"done"}'), []);
  assert.deepEqual(parser.end(), [{ type: 'done' }]);
});

test('a line that is no JSON throws', () => {
  const parser = new NdjsonParser();

  assert.throws(() => parser.push('<html>\n'), SyntaxError);
});
