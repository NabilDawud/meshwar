/**
 * An item shows up once its first try did not work. A chat shows its own waiting messages, so there the panel leaves them out.
 */
export function itemsToShow(items, page) {
    return items.filter((item) => item.problem && (item.isRefused || !isInItsChat(item, page)));
}

function isInItsChat(item, page) {
    return page.startsWith('/chat/') && item.url === `/api${page}`;
}

/**
 * What still waits, on every page.
 */
export const waitingPanel = () => ({
    items: [],
    sent: null,
    isSignedOut: false,

    init() {
        const refresh = () => {
            this.items = itemsToShow(window.outbox.items, location.pathname);
        };

        refresh();
        window.outbox.addEventListener('change', refresh);
        window.outbox.addEventListener('sent', ({ detail: { item } }) => {
            if (itemsToShow([item], location.pathname).length > 0) {
                this.sent = item.label;
            }
        });
        window.addEventListener('signed-out', () => {
            this.isSignedOut = true;
        });
    },

    remove(item) {
        if (item.isRefused || confirm('هل تريد حذفه دون إرساله؟')) {
            window.outbox.remove(item.id);
        }
    },
});
