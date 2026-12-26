import assert from 'node:assert/strict';
import { test } from 'node:test';
import { stopGroups } from '../../resources/js/stop-groups.js';

const stop = (id, municipality, area) => ({ id, municipality, ...(area ? { area } : {}) });
const inGroups = (stops) => stopGroups(stops).map((group) => [group.name, group.stops.map(({ id }) => id)]);

test('puts the stops of one town together, in the order of the list', () => {
    const groups = inGroups([stop('a', 'خان يونس'), stop('b', 'دير البلح'), stop('c', 'خان يونس')]);

    assert.deepEqual(groups, [['خان يونس', ['a', 'c']], ['دير البلح', ['b']]]);
});

test('splits a large town into its areas', () => {
    const groups = inGroups([stop('a', 'غزة', 'تل الهوا'), stop('b', 'غزة', 'الرمال'), stop('c', 'غزة', 'تل الهوا')]);

    assert.deepEqual(groups, [['غزة - تل الهوا', ['a', 'c']], ['غزة - الرمال', ['b']]]);
});

test('still works with a list the phone saved before there were areas', () => {
    assert.deepEqual(inGroups([stop('a', 'غزة'), stop('b', 'غزة')]), [['غزة', ['a', 'b']]]);
});

test('has no groups while the list is empty', () => {
    assert.deepEqual(stopGroups([]), []);
});
