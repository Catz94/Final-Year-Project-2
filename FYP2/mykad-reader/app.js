import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFile } from 'node:child_process';
import pcsclite from 'pcsclite';

const currentDir = path.dirname(fileURLToPath(import.meta.url));
const toolsDir = path.join(currentDir, 'tools');
const outputFile = path.join(toolsDir, 'output.txt');
const port = Number(process.env.MYKAD_READER_PORT || 5102);

let readerReady = false;
let cardPresent = false;
let scanning = false;
let scanSequence = 0;
let latestScan = null;

function parseOutput(output) {
  const field = (pattern) => output.match(pattern)?.[1]?.trim() || '';
  const icNumber = field(/(?:^|\n)IC:\s*([0-9 -]+)/i).replace(/[ -]/g, '');
  const fullName = field(/(?:^|\n)Name:\s*(.+)/i).replace(/\s+/g, ' ').trim();
  const genderRaw = field(/(?:^|\n)Sex:\s*(.+)/i).toLowerCase();
  const dateOfBirth = field(/(?:^|\n)DOB:\s*(\d{4}-\d{2}-\d{2})/i);
  const addressBlock = field(/(?:^|\n)Address:\s*([\s\S]*?)(?=\nReading JPN file 5|$)/i);
  const address = addressBlock.split(/\r?\n/).map((line) => line.trim()).filter(Boolean).join(', ');
  const gender = genderRaw.startsWith('m') ? 'Male' : genderRaw.startsWith('f') ? 'Female' : '';

  if (!/^\d{12}$/.test(icNumber) || !fullName || !dateOfBirth || !gender || !address) {
    return null;
  }

  return { icNumber, fullName, dateOfBirth, gender, address };
}

async function scanCard() {
  if (scanning) return;
  scanning = true;
  latestScan = { id: ++scanSequence, status: 'reading' };

  try {
    try { fs.unlinkSync(outputFile); } catch {}
    await new Promise((resolve, reject) => {
      execFile('cmd.exe', ['/d', '/c', 'run.bat'], {
        cwd: toolsDir,
        timeout: 45000,
        windowsHide: true,
        encoding: 'utf8',
      }, (error) => error ? reject(error) : resolve());
    });
    const output = fs.readFileSync(outputFile, 'utf8');
    const profile = parseOutput(output);
    latestScan = profile
      ? { id: scanSequence, status: 'success', profile }
      : { id: scanSequence, status: 'invalid' };
  } catch (error) {
    console.error('MyKad scan failed:', error.message);
    latestScan = { id: scanSequence, status: 'invalid' };
  } finally {
    try { fs.unlinkSync(outputFile); } catch {}
    for (let index = 1; index <= 6; index += 1) {
      try { fs.unlinkSync(path.join(toolsDir, `jpn${index}`)); } catch {}
    }
    scanning = false;
  }
}

const pcsc = pcsclite();
pcsc.on('reader', (reader) => {
  readerReady = true;
  console.log(`MyKad reader available: ${reader.name}`);

  reader.on('status', (status) => {
    const changes = reader.state ^ status.state;
    if ((changes & reader.SCARD_STATE_PRESENT) && (status.state & reader.SCARD_STATE_PRESENT)) {
      cardPresent = true;
      scanCard();
    }
    if ((changes & reader.SCARD_STATE_EMPTY) && (status.state & reader.SCARD_STATE_EMPTY)) {
      cardPresent = false;
      if (!scanning) latestScan = null;
    }
  });

  reader.on('end', () => { readerReady = false; cardPresent = false; });
  reader.on('error', (error) => console.error('Reader error:', error.message));
});
pcsc.on('error', (error) => console.error('PC/SC error:', error.message));

function sendJson(response, statusCode, payload) {
  response.writeHead(statusCode, {
    'Content-Type': 'application/json; charset=utf-8',
    'Cache-Control': 'no-store',
    'Access-Control-Allow-Methods': 'GET, OPTIONS',
    'Access-Control-Allow-Headers': 'Content-Type',
    'Access-Control-Allow-Private-Network': 'true',
  });
  response.end(JSON.stringify(payload));
}

const server = http.createServer((request, response) => {
  const origin = request.headers.origin || '';
  const localOrigin = /^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/i.test(origin);
  if (origin && !localOrigin) return sendJson(response, 403, { error: 'Origin not allowed' });
  if (localOrigin) response.setHeader('Access-Control-Allow-Origin', origin);
  response.setHeader('Vary', 'Origin');

  if (request.method === 'OPTIONS') return sendJson(response, 204, {});
  const url = new URL(request.url, `http://127.0.0.1:${port}`);
  if (request.method !== 'GET') return sendJson(response, 405, { error: 'Method not allowed' });

  if (url.pathname === '/health') {
    return sendJson(response, 200, { service: 'mykad-reader', readerReady, cardPresent });
  }
  if (url.pathname === '/status') {
    return sendJson(response, 200, {
      readerReady,
      cardPresent,
      scanning,
      latestScanId: latestScan?.id || null,
      latestScanStatus: latestScan?.status || null,
    });
  }
  if (url.pathname === '/result') {
    if (!localOrigin) return sendJson(response, 403, { error: 'A local Patient UI page is required' });
    const requestedId = Number(url.searchParams.get('id'));
    if (!latestScan || latestScan.id !== requestedId) return sendJson(response, 404, { error: 'Result not found' });
    return sendJson(response, 200, latestScan);
  }
  return sendJson(response, 404, { error: 'Not found' });
});

server.listen(port, '127.0.0.1', () => {
  console.log(`MyKad local bridge listening on http://127.0.0.1:${port}`);
  console.log('Insert a card after opening the Patient UI to read it.');
});

process.on('SIGINT', () => {
  server.close(() => process.exit(0));
  try { pcsc.close(); } catch {}
});
