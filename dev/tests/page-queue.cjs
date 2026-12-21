// Run from the repository root with Node 18+.
const assert = require('node:assert/strict');
global.window = global;
global.rpQueueText = { failed: 'Invalid response', retry: 'Retry %d' };
require('../../js/rp-page-queue.js');

(async () => {
	const people = Array.from({length: 501}, (_, i) => String(i));
	const waits = [], received = [];
	global.setTimeout = (fn, delay) => { waits.push(delay); fn(); };
	const failures = [524, 502, 503];
	let finished = 0;
	global.fetch = async (_, { body }) => {
		const ids = body.getAll('persons[]');
		assert.deepEqual(ids, people.slice(received.length, received.length + ids.length));
		if (failures.length) {
			assert.equal(ids.length, [2, 5, 10][failures.length - 1]);
			return new Response('<html>', {status: failures.shift()});
		}
		if (body.get('rp_mode') === 'finish') {
			finished++;
			return Response.json({success:true, data:{finished:true}});
		}
		assert.ok(ids.length > 0 && ids.length <= 20);
		const processed = Math.min(ids.length, 7);
		received.push(...ids.slice(0, processed));
		return Response.json({success:true, data:{processed}});
	};
	const run = () => rpPageQueue.run('/', 'test', 1, people, count => assert.equal(count, received.length), () => {});
	await run();
	assert.deepEqual(received, people);
	assert.equal(finished, 1);
	assert.deepEqual(waits.slice(0,3), [2000,4000,8000]);
	for (const [status, attempts] of [[403,1],[524,4],[200,1]]) {
		let calls = 0;
		global.fetch = async () => { calls++; return new Response('<html>', {status}); };
		await assert.rejects(run, {message:status === 200 ? 'Invalid response' : 'HTTP ' + status});
		assert.equal(calls, attempts);
	}
	console.log('PASS 501 people, partial batches, retries, HTTP and invalid JSON');
})().catch(error => { console.error(error); process.exitCode = 1; });
