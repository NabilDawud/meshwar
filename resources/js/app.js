import Alpine from 'alpinejs';
import { isAtBottom, mergeMessages, waitingMessages } from './chat-messages.js';
import { counted } from './counted.js';
import { dayText, daysFrom, gazaClock, gazaDay, timeChoices } from './gaza-time.js';
import { News, showAlert } from './news.js';
import { acceptArabicDigits, addAmounts, fareBetween, fareText, readAmount } from './numbers.js';
import { moveOlderQueues } from './older-queues.js';
import { Outbox } from './outbox.js';
import { passedStopQuestion } from './passed-stop.js';
import { PhoneAlerts } from './phone-alerts.js';
import { dialLink } from './phone-number.js';
import { ratingId, withRatings } from './ratings.js';
import { dangerOnTheWay, isOldPosition, peopleAtStops, routeLine } from './route-line.js';
import { ageText, positionAge, SavedCopies } from './saved-copy.js';
import { ask } from './server.js';
import { stopGroups } from './stop-groups.js';
import { streetPassengers } from './street-passengers.js';
import { waitingPanel } from './waiting-panel.js';

const RETRY_EVERY = 15000;
const GIVE_UP_AFTER = 30000;

let isSignedOut = false;

async function askAndNotice(...question) {
    const answer = await ask(...question);

    if (answer.isSignedOut && !isSignedOut) {
        isSignedOut = true;
        window.dispatchEvent(new Event('signed-out'));
    }

    return answer;
}

window.server = {
    get: (url) => askAndNotice('GET', url, undefined, { timeout: GIVE_UP_AFTER }),
    post: (url, body = {}, timeout = GIVE_UP_AFTER) => askAndNotice('POST', url, body, { timeout }),
    delete: (url) => askAndNotice('DELETE', url, undefined, { timeout: GIVE_UP_AFTER }),
};

// Asks for the storage each time, because on a phone that blocks it even its name fails
const storage = {
    getItem: (key) => localStorage.getItem(key),
    setItem: (key, value) => localStorage.setItem(key, value),
    removeItem: (key) => localStorage.removeItem(key),
};

window.outbox = new Outbox(storage, (url, body) => window.server.post(url, body));
window.savedCopies = new SavedCopies(storage);
window.ageText = ageText;
window.positionAge = positionAge;
window.waitingPanel = waitingPanel;
window.streetPassengers = streetPassengers;
window.passedStopQuestion = passedStopQuestion;
window.stopGroups = stopGroups;
window.counted = counted;
window.gazaClock = gazaClock;
window.gazaDay = gazaDay;
window.dayText = dayText;
window.daysFrom = daysFrom;
window.timeChoices = timeChoices;
window.routeLine = routeLine;
window.dangerOnTheWay = dangerOnTheWay;
window.isOldPosition = isOldPosition;
window.peopleAtStops = peopleAtStops;
window.fareBetween = fareBetween;
window.fareText = fareText;
window.dialLink = dialLink;
window.chatMessages = { isAtBottom, mergeMessages, waitingMessages };
window.News = News;
window.showAlert = showAlert;
window.phoneAlerts = (key) => new PhoneAlerts({
    key,
    isAllowed: () => Notification.permission === 'granted',
    isForbidden: () => window.Notification?.permission === 'denied',
    storage,
    post: (url, body) => window.server.post(url, body),
    pushManager: async () => (await navigator.serviceWorker.ready).pushManager,
});
window.ratings = { ratingId, withRatings };
window.readAmount = readAmount;
window.addAmounts = addAmounts;
acceptArabicDigits(document);

// The map script is larger than the rest of the app together, so only the pages with a map ask for it
window.loadGazaMap = () => import('./gaza-map.js');

try {
    moveOlderQueues(localStorage, window.outbox);
} catch {
    // Storage is blocked, so there is nothing to move
}

/**
 * Repeats a request, but never starts one before the last has its answer. On weak internet that can take longer than the wait.
 */
window.repeatEvery = (milliseconds, task) => {
    let isRunning = false;

    setInterval(async () => {
        if (isRunning) return;

        isRunning = true;
        try {
            await task();
        } finally {
            isRunning = false;
        }
    }, milliseconds);
};

window.Alpine = Alpine;
Alpine.start();

// Not before the page is ready, or it would miss that something was sent and still show it as waiting
document.addEventListener('DOMContentLoaded', () => {
    window.outbox.send();
    window.addEventListener('online', () => window.outbox.send());
    window.addEventListener('storage', () => window.outbox.load());
    window.addEventListener('pageshow', (event) => event.persisted && window.outbox.send());
    window.repeatEvery(RETRY_EVERY, async () => {
        if (!isSignedOut && window.outbox.items.some((item) => !item.isRefused)) {
            await window.outbox.send();
        }
    });
});
