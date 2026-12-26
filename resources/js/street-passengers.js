import { gazaDay } from './gaza-time.js';
import { fareBetween, latinDigits, readAmount } from './numbers.js';
import { peopleAtStops } from './route-line.js';

const WAITING = 'street_';

const onBoardOf = (entry) => entry.seats - entry.got_off;
const sum = (numbers) => Math.round(numbers.reduce((total, number) => total + number, 0) * 100) / 100;

/**
 * The passengers a driver picks up without a booking. It sits inside the driver home, which
 * knows isTripActive, lastLandmark and the direction.
 *
 * What the driver taps is on the list at once and waits in the outbox until the server has it. Every change of an entry
 * replaces the one still waiting and carries it along, so only one message per entry is ever sent.
 */
export const streetPassengers = ({ url, today, stops, seatCount }) => ({
    saved: [],
    entries: [],
    rides: [],
    today,
    phoneDay: gazaDay(),
    answers: 0,
    app: null,
    private: null,
    freeSeats: null,
    loadProblem: null,
    seatCount,
    stops,
    count: 1,
    openKey: null,
    form: {},
    notice: null,
    isProblem: false,

    async init() {
        this.refresh();
        window.outbox.addEventListener('change', () => this.refresh());
        window.outbox.addEventListener('sent', ({ detail: { item, data } }) => {
            if (item.id.startsWith(WAITING)) {
                this.replace(item.body.key, data);
            } else if (item.id === 'trip_end') {
                this.load();
            }
        });
        window.addEventListener('online', () => this.load());
        window.repeatEvery(60000, () => this.load());
        await this.load();
    },

    async load() {
        const { answers } = this;
        const { ok, data, problem } = await window.server.get(url);
        this.loadProblem = problem;
        if (!ok) return;

        // The driver has changed something meanwhile, so this list may be older than what the card already knows
        if (answers !== this.answers) {
            return this.load();
        }

        this.today = data.day;
        this.phoneDay = gazaDay();
        this.saved = data.passengers;
        this.app = data.app;
        this.private = data.private;
        this.rides = data.rides;
        this.freeSeats = data.free_seats;
        this.refresh();
    },

    replace(key, { passenger, free_seats: freeSeats }) {
        const known = this.saved.find((entry) => entry.key === key);
        this.answers += 1;
        this.freeSeats = freeSeats;

        if (passenger === null) {
            this.saved = this.saved.filter((entry) => entry.key !== key);
        } else if (!known) {
            this.saved = [...this.saved, passenger];
        } else if (passenger.revision >= known.revision) {
            this.saved = this.saved.map((entry) => (entry.key === key ? passenger : entry));
        }

        this.refresh();
    },

    /**
     * What the server has, with everything that still waits on this phone laid over it.
     */
    refresh() {
        const waiting = window.outbox.items
            .filter((item) => item.id.startsWith(WAITING) && !item.isRefused && item.body.day === this.today)
            .map((item) => item.body);
        const entries = new Map(this.saved.map((entry) => [entry.key, entry]));

        waiting.forEach((body) => {
            const entry = { got_off: 0, ...entries.get(body.key), ...body };
            if (entry.is_removed || !entry.seats) {
                entries.delete(body.key);
            } else {
                entries.set(body.key, entry);
            }
        });

        this.entries = [...entries.values()];
    },

    /**
     * The stops in the order of this trip, with who gets on and off at each and where the vehicle was last seen.
     */
    way() {
        const ordered = this.isTwoWay && this.activeDirection === 'return' ? stops.slice().reverse() : stops;
        const here = this.isTripActive ? ordered.findIndex((stop) => stop.name === this.lastLandmark) : -1;
        const people = peopleAtStops(ordered.map((stop) => stop.name), this.rides);

        return ordered.map((stop, index) => {
            const { willGetOn, gotOn, willGetOff, gotOff } = people[index];
            const words = [['يصعد', willGetOn], ['صعد', gotOn], ['ينزل', willGetOff], ['نزل', gotOff]]
                .filter(([, number]) => number > 0)
                .map(([verb, number]) => `${verb} ${this.peopleText(number)}`);

            return { ...stop, people: words, isHere: index === here, isPassed: index < here };
        });
    },

    onBoard() {
        return this.isTripActive ? this.entries.filter((entry) => onBoardOf(entry) > 0) : [];
    },

    gotOff() {
        return this.isTripActive ? this.entries.filter((entry) => onBoardOf(entry) <= 0) : this.entries;
    },

    seatsOnBoard(entry) {
        return onBoardOf(entry);
    },

    peopleText(number) {
        if (number === 1) return 'راكب';
        if (number === 2) return 'راكبان';

        return number <= 10 ? `${number} ركاب` : `${number} راكباً`;
    },

    /**
     * The server says which day it is, because the date of the phone may be wrong. The phone only notices midnight.
     */
    startNewDay() {
        if (this.phoneDay === gazaDay()) return;

        this.phoneDay = gazaDay();
        this.today = this.phoneDay;
        this.saved = [];
        this.load();
    },

    add() {
        this.startNewDay();
        const entry = { key: `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`, revision: 0 };
        const seats = this.count;
        this.count = 1;

        return this.change(entry, { seats });
    },

    async change(entry, changes) {
        const answer = await window.outbox.add(this.itemFor(entry, changes));

        if (answer.isRefused) {
            this.notice = answer.problem;
            this.isProblem = true;
        } else {
            this.notice = answer.data?.warning ?? null;
            this.isProblem = false;
        }

        return answer;
    },

    itemFor({ key, revision }, changes) {
        const { client_mutation_id: olderMessage, ...waiting } = window.outbox.find(WAITING + key)?.body ?? {};
        const body = { key, day: this.today, ...waiting, ...changes, revision: Math.max(revision, waiting.revision ?? 0) + 1 };

        return { id: WAITING + key, label: 'راكب بدون حجز', details: detailsOf(body), url, body };
    },

    getOff(entry, people) {
        return this.change(entry, { got_off: entry.got_off + people });
    },

    remove(entry) {
        if (!confirm('هل تريد حذف هذا الراكب من سجل اليوم؟ يُحذف المبلغ معه.')) return;

        this.openKey = null;

        return this.change(entry, { is_removed: true });
    },

    /**
     * The server lets everybody off when the trip ends. An entry it doesn't have yet would arrive after that.
     */
    tripEnded() {
        this.letOff(this.entries.filter((entry) => window.outbox.find(WAITING + entry.key)));
    },

    /**
     * Whoever is still on board belongs to a trip whose end the server never heard of.
     */
    tripStarted() {
        this.letOff(this.entries);
    },

    letOff(entries) {
        entries
            .filter((entry) => onBoardOf(entry) > 0)
            .forEach((entry) => window.outbox.keep(this.itemFor(entry, { got_off: entry.seats })));
    },

    open(entry) {
        this.openKey = entry.key;
        this.form = {
            seats: entry.seats,
            paid: String(entry.paid_ils ?? ''),
            paid_by: entry.paid_by ?? null,
            name: entry.name ?? '',
            phone: entry.phone ?? '',
            hasContact: Boolean(entry.name || entry.phone),
            from: stops[0]?.name,
            to: stops.at(-1)?.name,
        };
    },

    suggestion() {
        return sum([fareBetween(stops, this.form.from, this.form.to) * this.form.seats]);
    },

    hasUnreadableAmount() {
        return this.form.paid?.trim() !== '' && readAmount(this.form.paid) === null;
    },

    async saveDetails() {
        const entry = this.entries.find(({ key }) => key === this.openKey);
        if (!entry || this.hasUnreadableAmount()) return;

        const typed = {
            seats: this.form.seats,
            paid_ils: readAmount(this.form.paid),
            paid_by: this.form.paid_by,
            name: this.form.name.trim() || null,
            phone: latinDigits(this.form.phone).trim() || null,
        };
        const changes = Object.fromEntries(Object.entries(typed).filter(([field, value]) => value !== (entry[field] ?? null)));

        if (Object.keys(changes).length > 0) {
            const { isRefused } = await this.change(entry, changes);
            if (isRefused) return;
        }

        this.openKey = null;
    },

    /**
     * The day's money. Without the app passengers and private trips from the server there is no total.
     */
    day() {
        const street = {
            passengers: sum(this.entries.map((entry) => entry.seats)),
            ils: sum(this.entries.map((entry) => entry.paid_ils ?? 0)),
        };

        return {
            street,
            total: this.app && this.private ? sum([street.ils, this.app.ils, this.private.ils]) : null,
            withoutAmount: this.entries.filter((entry) => (entry.paid_ils ?? null) === null).length + (this.app?.without_amount ?? 0),
        };
    },
});

/**
 * What the waiting list says about an entry. It never shows a name or a number.
 */
function detailsOf({ seats, paid_ils: paid, is_removed: isRemoved }) {
    return [
        isRemoved ? 'حذف' : null,
        seats ? `العدد: ${seats}` : null,
        paid === undefined || paid === null ? null : `المبلغ: ${paid} ₪`,
    ].filter(Boolean).join('، ');
}
