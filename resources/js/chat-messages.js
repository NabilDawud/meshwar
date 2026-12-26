/**
 * The messages of a conversation in order, after newer ones arrived. One that comes twice is shown once.
 */
export function mergeMessages(known, arrived) {
    const byId = new Map([...known, ...arrived].map((message) => [message.id, message]));

    return [...byId.values()].sort((a, b) => a.created_at.localeCompare(b.created_at) || a.id - b.id);
}

/**
 * Whether someone reads the newest messages. A few pixels don't matter, because phones round them.
 */
export function isAtBottom({ scrollTop, clientHeight, scrollHeight }) {
    return scrollHeight - scrollTop - clientHeight < 40;
}

/**
 * The messages of one chat that are still on this phone. With a refusal the server said no, and the person decides.
 */
export function waitingMessages(items, offerId) {
    return items
        .filter((item) => item.url === `/api/chat/${offerId}`)
        .map((item) => ({
            outboxId: item.id,
            client_mutation_id: item.body.client_mutation_id,
            message: item.body.message,
            is_me: true,
            refusal: item.isRefused ? item.problem : null,
            savedAt: item.savedAt,
        }));
}
