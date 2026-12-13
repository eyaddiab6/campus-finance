import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('./browser-diagnostics.js', import.meta.url), 'utf8');
function harness(hostname = 'localhost') {
  const callbacks = new Map();
  let ready, tick, panel;
  const context = {
    location: { hostname }, innerWidth: 390, innerHeight: 844,
    document: { documentElement: { scrollWidth: 390 }, body: { append(value) { panel = value; } }, createElement() { return { style: {}, setAttribute() {} }; } },
    addEventListener(name, callback) { assert.equal(name, 'DOMContentLoaded'); ready = callback; },
    setInterval(callback) { tick = callback; },
    // Deliberately fail if this local-only diagnostic ever tries to upload data.
    fetch() { throw new Error('Diagnostics must not send network requests'); },
    PerformanceObserver: class {
      static supportedEntryTypes = ['largest-contentful-paint', 'layout-shift', 'event', 'measure'];
      constructor(callback) { this.callback = callback; }
      observe(options) { callbacks.set(options.type, this.callback); }
    },
  };
  runInNewContext(source, context);
  ready?.();
  return {
    callbacks,
    send(type, entries) { callbacks.get(type)({ getEntries: () => entries }); },
    text() { tick?.(); return panel?.textContent; },
  };
}

test('anchors the CLS window at the first shift and ignores recent-input shifts', () => {
  const page = harness();
  page.send('layout-shift', [900, 1700, 2500, 3300, 4100, 4900, 5700].map(startTime => ({ startTime, value: 0.01, hadRecentInput: false })));
  page.send('layout-shift', [{ startTime: 5800, value: 1, hadRecentInput: true }]);
  assert.match(page.text(), /CLS=0\.0700/);
});

test('uses the longest event for each interaction and only fixed measure names', () => {
  const page = harness();
  page.send('event', [{ interactionId: 1, duration: 56 }, { interactionId: 1, duration: 72 }, { interactionId: 2, duration: 24 }]);
  page.send('measure', [{ name: 'CheckoutCompleted', duration: 1302 }, { name: 'UntrustedSensitiveLabel', duration: 99 }]);
  assert.match(page.text(), /INP\(sample\)=72ms interactions=2/);
  assert.match(page.text(), /CheckoutCompleted=1302ms/);
  assert.doesNotMatch(page.text(), /UntrustedSensitiveLabel/);
});

test('does not install diagnostics on a nonlocal deployment', () => {
  const page = harness('campus.example.test');
  assert.equal(page.callbacks.size, 0);
  assert.equal(page.text(), undefined);
});
