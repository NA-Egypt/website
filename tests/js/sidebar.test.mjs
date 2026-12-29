// Which menu link is highlighted. Runs with node --test tests/js and from DashboardNavigationTest.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { currentLinkIndex } from '../../resources/js/sidebar.js';

const base = 'https://example.test/ar';
const menu = ['/group', '/committee-reports', '/committee-reports/archive', '/store', '/store/reports', '/group'].map((p) => base + p);
const highlighted = (path) => currentLinkIndex(menu, base + path);

test('the exact page wins over its parent', () => {
    assert.equal(highlighted('/committee-reports/archive'), 2);
    assert.equal(highlighted('/committee-reports'), 1);
});

test('a page inside a section highlights that section', () => {
    assert.equal(highlighted('/group/show/5'), 0);
    assert.equal(highlighted('/committee-reports/12/edit'), 1);
});

test('query strings, anchors and trailing slashes do not matter', () => {
    assert.equal(highlighted('/store/?page=2#top'), 3);
});

test('a similar name is not a match, and other pages highlight nothing', () => {
    assert.equal(highlighted('/stores'), -1);
    assert.equal(highlighted('/dashboard'), -1);
});
