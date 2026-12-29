// Rules of the dashboard's shared message. Runs with node --test tests/js and from FlashMessagesTest.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { displayTime, kpiReverter } from '../../resources/js/notify.js';

test('errors and warnings stay until closed', () => {
    assert.equal(displayTime({ type: 'error', message: 'No' }), 0);
    assert.equal(displayTime({ type: 'warning', message: 'Careful' }), 0);
});

test('undo and long messages get more time', () => {
    const plain = displayTime({ message: 'Saved' });
    assert.ok(displayTime({ message: 'Deleted', canUndo: true }) > plain);
    assert.ok(displayTime({ message: 'x'.repeat(300) }) > plain);
});

test('undo puts back only what that delete changed', () => {
    const kpis = { total: 10, online: 4, label: 'a' };
    const before = { ...kpis };
    kpis.total--;
    const revert = kpiReverter(before, kpis);
    kpis.total--; // a second delete, before the first is undone
    kpis.online--;
    revert();
    assert.deepEqual(kpis, { total: 9, online: 3, label: 'a' });
});
