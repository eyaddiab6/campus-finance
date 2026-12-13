/* Opt-in localhost measurement overlay; no network requests, storage, user identifiers or financial values. */
(() => {
  if (!['localhost', '127.0.0.1'].includes(location.hostname)) return;
  let lcp = null, cls = 0, sessionScore = 0, sessionStart = -Infinity, previousShift = -Infinity;
  const interactions = new Map();
  const timings = {};
  const supported = PerformanceObserver.supportedEntryTypes;
  if (supported.includes('measure')) new PerformanceObserver(list => {
    for (const entry of list.getEntries()) if (['ApiRequestCompleted', 'CheckoutCompleted', 'MealPlanActivationCompleted'].includes(entry.name)) timings[entry.name] = Math.round(entry.duration);
  }).observe({ type: 'measure', buffered: true });
  if (supported.includes('largest-contentful-paint')) new PerformanceObserver(list => {
    for (const entry of list.getEntries()) lcp = entry.startTime;
  }).observe({ type: 'largest-contentful-paint', buffered: true });
  if (supported.includes('layout-shift')) new PerformanceObserver(list => {
    for (const entry of list.getEntries()) {
      if (entry.hadRecentInput) continue;
      if (entry.startTime - previousShift < 1000 && entry.startTime - sessionStart < 5000) sessionScore += entry.value;
      else { sessionScore = entry.value; sessionStart = entry.startTime; }
      previousShift = entry.startTime; cls = Math.max(cls, sessionScore);
    }
  }).observe({ type: 'layout-shift', buffered: true });
  if (supported.includes('event')) new PerformanceObserver(list => {
    for (const entry of list.getEntries()) if (entry.interactionId) interactions.set(entry.interactionId, Math.max(interactions.get(entry.interactionId) ?? 0, entry.duration));
  }).observe({ type: 'event', buffered: true, durationThreshold: 16 });
  addEventListener('DOMContentLoaded', () => {
    const panel = document.createElement('aside');
    panel.setAttribute('aria-label', 'Local verification metrics');
    Object.assign(panel.style, { position: 'fixed', bottom: '0', right: '0', zIndex: '2147483647', background: '#111', color: '#fff', padding: '6px', font: '11px monospace', maxWidth: '95vw', pointerEvents: 'none' });
    document.body.append(panel);
    setInterval(() => {
      const durations = [...interactions.values()].sort((a,b) => b-a);
      const inp = durations[Math.floor(durations.length / 50)];
      // This sample is provisional: sub-16ms events are not delivered by Event Timing.
      panel.textContent = `LOCAL ${innerWidth}x${innerHeight} overflow=${Math.max(0, document.documentElement.scrollWidth-innerWidth)}px | LCP=${lcp?.toFixed(0) ?? 'pending'}ms CLS=${cls.toFixed(4)} INP(sample)=${inp ?? 'unavailable'}ms interactions=${durations.length}`;
      panel.textContent += ' | ' + Object.entries(timings).map(([key, value]) => key + '=' + value + 'ms').join(' ');
    }, 500);
  });
})();
