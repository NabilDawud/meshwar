import assert from 'node:assert/strict';
import { test } from 'node:test';
import { isAtBottom, mergeMessages, waitingMessages } from '../../resources/js/chat-messages.js';

const message = (id, second, text = 'نعم') => ({ id, message: text, created_at: `2027-01-02T09:00:${second}.000000Z` });

test('new messages are added after the known ones', () => {
    const merged = mergeMessages([message(1, '10'), message(2, '20')], [message(3, '30')]);

    assert.deepEqual(merged.map(({ id }) => id), [1, 2, 3]);
});

test('a message the phone already has is not shown twice', () => {
    const merged = mergeMessages([message(1, '10'), message(2, '20')], [message(2, '20'), message(3, '20')]);

    assert.deepEqual(merged.map(({ id }) => id), [1, 2, 3]);
});

test('a message that was saved late takes its own place', () => {
    const merged = mergeMessages([message(1, '10'), message(3, '30')], [message(2, '20')]);

    assert.deepEqual(merged.map(({ id }) => id), [1, 2, 3]);
});

test('someone who reads older messages is not at the bottom', () => {
    assert.equal(isAtBottom({ scrollTop: 100, clientHeight: 400, scrollHeight: 900 }), false);
});

test('a few pixels from the end still count as the bottom', () => {
    assert.equal(isAtBottom({ scrollTop: 470, clientHeight: 400, scrollHeight: 900 }), true);
});

test('a refused message stays in its chat with the reason, and one of another chat does not', () => {
    const items = [
        { id: 'a', url: '/api/chat/4', savedAt: 5, problem: 'closed', isRefused: true, body: { message: 'مرحبا', client_mutation_id: 'a' } },
        { id: 'b', url: '/api/chat/4', savedAt: 6, body: { message: 'نعم', client_mutation_id: 'b' } },
        { id: 'c', url: '/api/chat/40', savedAt: 7, body: { message: 'لا', client_mutation_id: 'c' } },
    ];

    const waiting = waitingMessages(items, 4);

    assert.deepEqual(waiting.map(({ outboxId, message, refusal }) => [outboxId, message, refusal]), [['a', 'مرحبا', 'closed'], ['b', 'نعم', null]]);
});
