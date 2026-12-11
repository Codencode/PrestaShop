/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
import {expect} from 'chai';
import ThumbnailRegenerator from '../../../js/pages/image-settings/thumbnail-regenerator';
import ImportBatchSizeCalculator from '../../../js/pages/import-data/ImportBatchSizeCalculator';

const state = (values = {}) => ({
  runId: 'a'.repeat(32), sequence: 0, status: 'running',
  domain: 'products', phase: 'generate', nextDomain: 'products', nextPhase: 'generate',
  processed: 0, total: 3, batchCount: 0, phaseFinished: false, errors: [], ...values,
});

describe('thumbnail regeneration requests', () => {
  let previousWindow;
  let previousMarkEnd;
  let client;
  let calls;

  beforeEach(() => {
    previousWindow = globalThis.window;
    previousMarkEnd = ImportBatchSizeCalculator.prototype.markImportEnd;
    calls = [];
    globalThis.window = {crypto: {getRandomValues: (bytes) => bytes.fill(1)}, $: {}};
    client = new ThumbnailRegenerator({
      startUrl: 'start', batchUrl: 'batch', cancelUrl: 'cancel', token: 'csrf',
      technicalError: 'Localized network error',
    });
  });

  afterEach(() => {
    if (previousWindow === undefined) {
      delete globalThis.window;
    } else {
      globalThis.window = previousWindow;
    }
    ImportBatchSizeCalculator.prototype.markImportEnd = previousMarkEnd;
  });

  it('prevents a second start and waits for the current batch before cancelling', async () => {
    let resolveBatch;
    const pending = new Promise((resolve) => { resolveBatch = resolve; });
    window.$.ajax = ({url}) => {
      calls.push(url);
      if (url === 'batch') return pending;

      return Promise.resolve(state({status: url === 'cancel' ? 'cancelled' : 'running'}));
    };
    let cancelled = false;
    const phases = [];
    client.on('phaseStarted', (domain, phase) => { phases.push([domain, phase]); });
    client.on('cancelled', () => { cancelled = true; });
    const completion = client.start([]);
    await client.start([]);
    await new Promise((resolve) => setImmediate(resolve));
    expect(calls).to.deep.equal(['start', 'batch']);
    client.stop();
    expect(calls).to.deep.equal(['start', 'batch']);
    resolveBatch(state({sequence: 1, batchCount: 1, processed: 1, nextPhase: 'watermark', phaseFinished: true}));
    await completion;
    expect(calls).to.deep.equal(['start', 'batch', 'cancel']);
    expect(cancelled).to.equal(true);
    expect(phases).to.deep.equal([['products', 'generate']]);
    expect(client.isRunning()).to.equal(false);
  });

  it('stops on a failed state even with error code zero', async () => {
    const replies = [state(), state({status: 'failed', errorCode: 0, errors: ['Localized image error']})];
    window.$.ajax = ({url}) => { calls.push(url); return Promise.resolve(replies.shift()); };
    let message;
    client.on('failed', (value) => { message = value; });
    await client.start([]);
    expect(calls).to.deep.equal(['start', 'batch']);
    expect(message).to.equal('Localized image error');
    expect(client.isRunning()).to.equal(false);
  });

  it('adapts using completed units and resets the limit on phase changes', async () => {
    const durations = [0, 1000, 1000, 1000, 1000, 1000];
    ImportBatchSizeCalculator.prototype.markImportEnd = function () { this.actualExecutionTime = durations.shift(); };
    const replies = [
      state(),
      state({sequence: 1, batchCount: 1, processed: 1}),
      state({sequence: 2, batchCount: 1, processed: 2}),
      state({sequence: 3, batchCount: 1, processed: 3}),
      state({sequence: 4, batchCount: 1, processed: 4, nextPhase: 'watermark', phaseFinished: true}),
      state({sequence: 5, phase: 'watermark', nextDomain: 'categories', nextPhase: 'generate', phaseFinished: true}),
      state({sequence: 6, domain: 'categories', nextDomain: 'categories', status: 'finished'}),
    ];
    window.$.ajax = ({url, data}) => {
      if (url === 'batch') calls.push(data.find((entry) => entry.name === 'limit').value);

      return Promise.resolve(replies.shift());
    };
    const phases = [];
    let finished = false;
    client.on('phaseStarted', (domain, phase) => { phases.push([domain, phase, calls.length]); });
    client.on('finished', () => { finished = true; });
    await client.start([]);
    expect(calls).to.deep.equal(['1', '1', '4', '4', '1', '1']);
    expect(phases).to.deep.equal([
      ['products', 'generate', 1], ['products', 'watermark', 5], ['categories', 'generate', 6],
    ]);
    expect(finished).to.equal(true);
    expect(client.isRunning()).to.equal(false);
  });

  it('reports a network failure without retrying', async () => {
    // jQuery rejects with a jqXHR rather than an Error instance.
    // eslint-disable-next-line prefer-promise-reject-errors
    window.$.ajax = ({url}) => { calls.push(url); return Promise.reject({status: 502}); };
    let message;
    client.on('failed', (value) => { message = value; });
    await client.start([]);
    expect(calls).to.deep.equal(['start']);
    expect(message).to.equal('Localized network error');
    expect(client.isRunning()).to.equal(false);
  });
});
