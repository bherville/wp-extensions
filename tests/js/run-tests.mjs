#!/usr/bin/env node
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { spawnSync } from 'node:child_process';
import vm from 'node:vm';

const root = resolve('.');

function walk(dir, exts) {
	const out = [];
	for (const entry of readdirSync(dir)) {
		if (entry === 'node_modules' || entry === '.git' || entry === 'dist') {
			continue;
		}
		const full = join(dir, entry);
		const st = statSync(full);
		if (st.isDirectory()) {
			out.push(...walk(full, exts));
		} else if (exts.some((ext) => full.endsWith(ext))) {
			out.push(full);
		}
	}
	return out;
}

function crc32(buf) {
	let c = 0xffffffff;
	for (let i = 0; i < buf.length; i++) {
		c ^= buf[i];
		for (let k = 0; k < 8; k++) {
			c = (c >>> 1) ^ (c & 1 ? 0xedb88320 : 0);
		}
	}
	return (c ^ 0xffffffff) >>> 0;
}

function makeChunk(type, data) {
	const typeBuf = Buffer.from(type, 'ascii');
	const lenBuf = Buffer.alloc(4);
	lenBuf.writeUInt32BE(data.length, 0);
	const crcBuf = Buffer.alloc(4);
	crcBuf.writeUInt32BE(crc32(Buffer.concat([typeBuf, data])), 0);
	return Buffer.concat([lenBuf, typeBuf, data, crcBuf]);
}

function makePng(extraChunks) {
	const sig = Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]);
	const ihdr = Buffer.alloc(13);
	ihdr.writeUInt32BE(1, 0);
	ihdr.writeUInt32BE(1, 4);
	ihdr[8] = 8; // bit depth
	ihdr[9] = 2; // RGB
	return Buffer.concat([sig, makeChunk('IHDR', ihdr), ...extraChunks, makeChunk('IEND', Buffer.alloc(0))]);
}

function makeItxt(keyword, text) {
	return makeChunk('iTXt', Buffer.concat([Buffer.from(keyword, 'latin1'), Buffer.from([0, 0, 0, 0, 0]), Buffer.from(text, 'utf8')]));
}

function makeText(keyword, text) {
	return makeChunk('tEXt', Buffer.concat([Buffer.from(keyword, 'latin1'), Buffer.from([0]), Buffer.from(text, 'latin1')]));
}

test('All plugin and theme JS files pass node --check syntax validation', () => {
	const jsFiles = [
		...walk(join(root, 'plugins/pix-gallery-ratings'), ['.js']),
		...walk(join(root, 'themes/pix-gallery'), ['.js']),
	];
	assert.ok(jsFiles.length >= 10, `Expected >= 10 JS files, found ${jsFiles.length}`);
	for (const file of jsFiles) {
		const res = spawnSync(process.execPath, ['--check', file], { encoding: 'utf8' });
		assert.equal(res.status, 0, `Syntax error in ${file}:\n${res.stderr}`);
	}
});

test('Portability audit: zero hardcoded personal domains in plugins/ or themes/', () => {
	const files = [
		...walk(join(root, 'plugins/pix-gallery-ratings'), ['.php', '.js', '.css']),
		...walk(join(root, 'themes/pix-gallery'), ['.php', '.js', '.css']),
	];
	const forbidden = ['bherville.com', 'pix.bherville'];
	const hits = [];
	for (const file of files) {
		const text = readFileSync(file, 'utf8');
		for (const needle of forbidden) {
			if (text.includes(needle)) {
				hits.push(`${file} contains ${needle}`);
			}
		}
	}
	assert.deepEqual(hits, [], `Hardcoded site reference(s) found:\n${hits.join('\n')}`);
});

test('pix-upload.js PNG parser extracts A1111, ComfyUI, pix:metadata, and pix:* chunks', async () => {
	const src = readFileSync(join(root, 'plugins/pix-gallery-ratings/assets/pix-upload.js'), 'utf8');
	const markerStart = src.indexOf('// ---- Pure-JS PNG AI metadata parser');
	const markerEnd = src.indexOf('document.addEventListener(\'DOMContentLoaded\'');
	assert.ok(markerStart > 0 && markerEnd > markerStart, 'Could not slice PNG parser from pix-upload.js');
	const slice = src.slice(markerStart, markerEnd);

	const context = {
		TextDecoder,
		Uint8Array,
		DataView,
		JSON,
		Promise,
		Object,
		Array,
		String,
		Math,
		parseInt,
		RegExp,
		Boolean,
		DecompressionStream: undefined,
		Response: undefined,
	};
	vm.createContext(context);
	vm.runInContext(slice, context);

	const parseFn = context.parsePngMetadata;
	assert.equal(typeof parseFn, 'function', 'parsePngMetadata should be defined');

	const fakeFile = (buf) => ({
		type: 'image/png',
		arrayBuffer: async () => buf.buffer.slice(buf.byteOffset, buf.byteOffset + buf.byteLength),
	});

	// A1111 parameters
	const a1111Png = makePng([
		makeText('parameters', '1girl, sunset sky\nNegative prompt: blurry, lowres\nSteps: 28, Sampler: Euler a, Model: myModel_v1'),
	]);
	const a1111 = await parseFn(fakeFile(a1111Png));
	assert.ok(a1111.gen, 'a1111.gen should be present');
	assert.equal(a1111.gen.generator, 'Automatic1111 / Forge');
	assert.equal(a1111.gen.model, 'myModel_v1');
	assert.equal(a1111.gen.prompt, '1girl, sunset sky');
	assert.equal(a1111.gen.negative, 'blurry, lowres');

	// Individual pix:* iTXt chunks
	const pixChunksPng = makePng([
		makeItxt('pix:title', 'Morning Mist'),
		makeItxt('pix:age_rating', 'pg-13'),
		makeItxt('pix:ai_origin', 'ai-generated'),
		makeItxt('pix:categories', 'Landscapes, Anime'),
		makeItxt('pix:tags', 'mist, sunrise, hills'),
		makeItxt('pix:series', 'Dawn'),
	]);
	const pixChunks = await parseFn(fakeFile(pixChunksPng));
	assert.ok(pixChunks.pix, 'pixChunks.pix should be present');
	assert.equal(pixChunks.pix.title, 'Morning Mist');
	assert.equal(pixChunks.pix.age_rating, 'pg-13');
	assert.deepEqual(Array.from(pixChunks.pix.categories), ['Landscapes', 'Anime']);
	assert.deepEqual(Array.from(pixChunks.pix.tags), ['mist', 'sunrise', 'hills']);
	assert.deepEqual(Array.from(pixChunks.pix.series), ['Dawn']);

	// ComfyUI prompt JSON
	const comfyPng = makePng([
		makeText('prompt', JSON.stringify({
			'1': { class_type: 'CheckpointLoaderSimple', inputs: { ckpt_name: 'dreamshaper.safetensors' } },
			'2': { class_type: 'CLIPTextEncode', inputs: { text: 'cyberpunk alley' } },
		})),
	]);
	const comfy = await parseFn(fakeFile(comfyPng));
	assert.ok(comfy.gen, 'comfy.gen should be present');
	assert.equal(comfy.gen.generator, 'ComfyUI');
	assert.equal(comfy.gen.model, 'dreamshaper.safetensors');
	assert.equal(comfy.gen.prompt, 'cyberpunk alley');

	// pix:metadata JSON chunk
	const pixMetaPng = makePng([
		makeItxt('pix:metadata', JSON.stringify({
			schema: 'pix-gallery/v1',
			title: 'Starlit Harbor',
			description: 'Calm night water.',
			age_rating: 'pg',
			ai_origin: 'ai-generated',
			categories: ['Landscapes'],
			tags: ['night', 'harbor'],
			series: ['Coastal'],
		})),
	]);
	const pixMeta = await parseFn(fakeFile(pixMetaPng));
	assert.ok(pixMeta.pix, 'pix metadata object should be present');
	assert.equal(pixMeta.pix.title, 'Starlit Harbor');
	assert.equal(pixMeta.pix.age_rating, 'pg');
	assert.deepEqual(Array.from(pixMeta.pix.tags), ['night', 'harbor']);
});
