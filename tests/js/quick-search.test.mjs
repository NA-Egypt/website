// Quick search and remembered filters. Runs with node --test tests/js and from QuickSearchTest.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { matchPages, normalize, pathKey } from '../../resources/js/quick-search.js';
import { filtersToRestore } from '../../resources/js/remember-filters.js';

const pages = [
    { title: 'أرشيف التقارير', section: 'التقارير والأجندات' },
    { title: 'المجموعات', section: 'الاجتماعات والمجموعات' },
    { title: 'Groups', section: 'Meetings & Groups' },
    { title: 'Online groups', section: 'Meetings & Groups' },
];
const titles = (query) => matchPages(pages, query).map((page) => page.title);

test('Arabic spelling variants find the same page', () => {
    assert.deepEqual(titles('ارشيف'), ['أرشيف التقارير']);
    assert.deepEqual(titles('أرشيـف'), ['أرشيف التقارير']);
    assert.equal(normalize('مجموعةُ'), normalize('مجموعه'));
});

test('names that start with the text come first, then names, then sections', () => {
    assert.deepEqual(titles('groups'), ['Groups', 'Online groups']);
    assert.deepEqual(titles('meetings online'), ['Online groups']);
    assert.deepEqual(titles('zzz'), []);
    assert.deepEqual(titles('  '), []);
});

test('a favourite is the same page in both languages', () => {
    assert.equal(pathKey('https://example.test/ar/group/'), '/group');
    assert.equal(pathKey('https://example.test/en/group?x=1'), '/group');
    assert.equal(pathKey('https://example.test/area'), '/area');
});

test('only filters that still fit the form are put back', () => {
    const fields = [{ name: 'status', options: ['', 'draft', 'approved'] }, { name: 'committee_id', options: ['', '4'] }, { name: 'search' }];
    assert.deepEqual(filtersToRestore({ status: 'draft', committee_id: '9', search: 'x', gone: '1' }, fields), { status: 'draft', search: 'x' });
    assert.deepEqual(filtersToRestore({ status: 'all' }, [{ name: 'status', options: ['all', 'pending'] }]), {});
});
