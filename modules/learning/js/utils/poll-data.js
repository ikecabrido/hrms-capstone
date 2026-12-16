/**
 * poll-data.js — Reusable polling loop for Learning API data endpoints.
 *
 * Prevents stale data by re-fetching on a timed interval and only
 * notifying listeners when the payload has actually changed (compared
 * by the `fetched_at` / `X-Data-As-Of` timestamp).
 *
 * Usage:
 *   import { pollData } from './utils/poll-data.js';
 *
 *   const stop = pollData(
 *     '/modules/learning/api/outbound/get-training-completion.php',
 *     { learner_id: 42 },
 *     (data, meta) => { console.log('fresh data:', data); },
 *     { intervalMs: 60000, staleAfterMs: 1800000 }
 *   );
 *
 *   // Stop polling when leaving the page:
 *   // stop();
 */

(function (global) {
  'use strict';

  /**
   * Read the API key from a meta tag or a global constant.
   * Adjust to match how your pages expose the X-API-Key value.
   */
  function resolveApiKey() {
    const meta = document.querySelector('meta[name="api-key"]');
    if (meta && meta.getAttribute('content')) {
      return meta.getAttribute('content');
    }
    if (typeof window.LD_API_KEY !== 'undefined') {
      return window.LD_API_KEY;
    }
    return null;
  }

  /**
   * Build a URL with query params, appending `since` when provided.
   */
  function buildUrl(endpoint, params, since) {
    const url = new URL(endpoint, window.location.origin);
    if (params) {
      Object.entries(params).forEach(([key, value]) => {
        if (value !== null && value !== undefined && value !== '') {
          url.searchParams.set(key, String(value));
        }
      });
    }
    if (since) {
      url.searchParams.set('since', since);
    }
    return url.toString();
  }

  /**
   * Extract a freshness timestamp from the response.
   * Prefers body.fetched_at, falls back to body.data.snapshot_date,
   * then the X-Data-As-Of header.
   */
  function extractFreshness(response, body) {
    if (body && body.fetched_at) return body.fetched_at;
    if (body && body.data && body.data.snapshot_date) return body.data.snapshot_date;
    const header = response.headers.get('X-Data-As-Of');
    if (header) return header;
    return null;
  }

  /**
   * Start a polling loop.
   *
   * @param {string} endpoint        Relative or absolute API URL
   * @param {object} params          Query-string parameters (filters)
   * @param {function} onUpdate      Callback(data, meta) fired on fresh data
   * @param {object} [opts]          Options
   * @param {number} [opts.intervalMs=60000] Poll interval in ms
   * @param {number} [opts.staleAfterMs=1800000] Age after which data is "stale"
   * @param {function} [opts.onStale]  Callback() when data exceeds staleAfterMs
   * @param {function} [opts.onError]  Callback(error) on fetch failure
   * @returns {function} stop()      Call to cancel the interval
   */
  function pollData(endpoint, params, onUpdate, opts = {}) {
    const intervalMs = opts.intervalMs || 60000;
    const staleAfterMs = opts.staleAfterMs || 1800000; // 30 minutes

    let lastSeen = null;        // last freshness timestamp we acted on
    let lastFetchAt = null;     // timestamp of last successful fetch
    let timer = null;
    let stopped = false;

    function tick() {
      if (stopped) return;

      const url = buildUrl(endpoint, params, lastSeen);
      const headers = {};
      const apiKey = resolveApiKey();
      if (apiKey) headers['X-API-Key'] = apiKey;
      headers['Accept'] = 'application/json';

      fetch(url, {
        credentials: 'same-origin',
        headers,
        cache: 'no-cache', // always revalidate; never serve from browser cache
      })
        .then(async (response) => {
          if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
          }
          const body = await response.json();
          return { response, body };
        })
        .then(({ response, body }) => {
          if (!body || !body.success) {
            if (opts.onError) opts.onError(new Error(body && body.error ? body.error : 'API returned success=false'));
            return;
          }

          const freshness = extractFreshness(response, body);
          lastFetchAt = Date.now();

          // Only notify listeners when data actually changed.
          if (freshness && freshness !== lastSeen) {
            lastSeen = freshness;
            onUpdate(body.data || body, {
              fetchedAt: freshness,
              count: body.count ?? null,
              endpoint,
            });
          }

          // Staleness advisory: if we haven't seen an update within the threshold.
          if (freshness && opts.onStale) {
            const freshnessMs = Date.parse(freshness);
            if (!Number.isNaN(freshnessMs) && Date.now() - freshnessMs > staleAfterMs) {
              opts.onStale({ endpoint, fetchedAt: freshness, ageMs: Date.now() - freshnessMs });
            }
          }
        })
        .catch((error) => {
          if (opts.onError) opts.onError(error);
        });
    }

    tick(); // immediate first fetch
    timer = setInterval(tick, intervalMs);

    return function stop() {
      stopped = true;
      if (timer) clearInterval(timer);
      timer = null;
    };
  }

  // Expose as ES module named export when imported, and as a global for script-tag use.
  global.pollData = pollData;
  if (typeof exports !== 'undefined') {
    exports.pollData = pollData;
  }
})(typeof window !== 'undefined' ? window : globalThis);
