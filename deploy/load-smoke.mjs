#!/usr/bin/env node
// Repeatable load smoke test for staging or a local server.
//
// Usage:
//   BASE_URL=https://staging.example.com CONCURRENCY=20 DURATION_SECONDS=30 \
//     node deploy/load-smoke.mjs
//
// This is a smoke test, not a capacity benchmark. Run it against the real
// Nginx + PHP-FPM staging stack with production-like data to size capacity.
import process from 'node:process';

const BASE = (process.env.BASE_URL || 'http://127.0.0.1:8000').replace(/\/+$/, '');
const CONCURRENCY = Math.max(1, Number(process.env.CONCURRENCY || 10));
const DURATION = Math.max(1, Number(process.env.DURATION_SECONDS || 20));
const ERROR_RATE_LIMIT = Number(process.env.MAX_ERROR_RATE || 0.01);
const TIMEOUT_MS = Number(process.env.REQUEST_TIMEOUT_MS || 15000);

const PATHS = (process.env.PATHS || [
  '/',
  '/venues',
  '/marketplace',
  '/packages',
  '/menus',
  '/vendors',
  '/gallery',
  '/check-availability',
  '/ready',
  '/up',
].join(',')).split(',').map((p) => p.trim()).filter(Boolean);

const results = [];
const deadline = Date.now() + DURATION * 1000;

async function worker(workerId) {
  let cursor = workerId;
  while (Date.now() < deadline) {
    const path = PATHS[cursor % PATHS.length];
    cursor += 1;
    const started = performance.now();
    try {
      const res = await fetch(BASE + path, {
        redirect: 'manual',
        signal: AbortSignal.timeout(TIMEOUT_MS),
        headers: { 'User-Agent': 'riwaj-grand-load-smoke/1.0' },
      });
      await res.arrayBuffer().catch(() => {});
      results.push({ path, status: res.status, ms: performance.now() - started });
    } catch (error) {
      results.push({ path, status: 0, ms: performance.now() - started, error: String(error) });
    }
  }
}

function percentile(values, p) {
  if (!values.length) return 0;
  const sorted = [...values].sort((a, b) => a - b);
  const index = Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1);
  return sorted[index];
}

console.log(`Load smoke: ${BASE} | concurrency=${CONCURRENCY} | duration=${DURATION}s | paths=${PATHS.length}`);

const started = Date.now();
await Promise.all(Array.from({ length: CONCURRENCY }, (_, i) => worker(i)));
const elapsed = (Date.now() - started) / 1000;

const latencies = results.map((r) => r.ms);
const errors = results.filter((r) => r.status === 0 || r.status >= 400);
const serverErrors = results.filter((r) => r.status >= 500);
const statusCounts = results.reduce((acc, r) => {
  const key = String(r.status);
  acc[key] = (acc[key] || 0) + 1;
  return acc;
}, {});

const summary = {
  requests: results.length,
  requestsPerSecond: Number((results.length / elapsed).toFixed(2)),
  statusCounts,
  errors: errors.length,
  serverErrors: serverErrors.length,
  errorRate: results.length ? Number((errors.length / results.length).toFixed(4)) : 0,
  latencyMs: {
    p50: Math.round(percentile(latencies, 50)),
    p95: Math.round(percentile(latencies, 95)),
    p99: Math.round(percentile(latencies, 99)),
    max: Math.round(Math.max(...latencies, 0)),
  },
};

console.log(JSON.stringify(summary, null, 2));

if (serverErrors.length || summary.errorRate > ERROR_RATE_LIMIT) {
  console.error(`Load smoke FAILED: ${serverErrors.length} server error(s), error rate ${summary.errorRate}`);
  process.exit(1);
}

console.log('Load smoke passed.');
