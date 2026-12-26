/**
 * Mishwar Gaza - Client-Side Offline Trip Planner
 * Runs deterministic corridor pathfinding in the browser without network access.
 */
class OfflineTripPlanner {
    constructor() {
        // Nothing, until this phone has routes from the server or from last time
        this.routes = null;
        this.demoRoutes = [];
        this.savedDay = null;
        this.init();
    }

    async init() {
        // Try fetching latest network graph; fall back to local offline cache
        try {
            const res = await fetch('/api/routes/graph');
            const data = await res.json();
            if (data.ok && data.routes) {
                this.routes = data.routes;
                this.savedDay = data.day;
                this.demoRoutes = data.demo_routes ?? [];
                localStorage.setItem('mishwar_route_graph', JSON.stringify({ day: data.day, routes: data.routes }));
            }
        } catch (e) {
            // No connection, or no answer the app can read
        }

        try {
            if (this.routes === null) {
                // An older copy is a plain list without hours, so nobody can tell from it who is running
                const saved = JSON.parse(localStorage.getItem('mishwar_route_graph'));
                this.routes = saved?.routes ?? null;
                this.savedDay = saved?.day ?? null;
            }
        } catch (e) {
            // Storage is blocked or holds something else
        }
    }

    // Nothing at all when this phone has no saved routes, because that does not mean that there is no route
    plan(from, to, day, time = '') {
        if (this.routes === null) {
            return null;
        }

        from = (from || '').trim().toLowerCase();
        to = (to || '').trim().toLowerCase();

        if (!from || !to || from === to) {
            return {
                ok: true,
                found: false,
                message: 'يرجى اختيار نقطتي انطلاق ووصول مختلفتين',
                itineraries: []
            };
        }

        // Each route that runs then, with where on it the trip starts and ends
        const lines = this.routes
            .map(route => ({
                route,
                hours: this.hoursOn(route, day),
                stops: route.stops,
                from: this.findIdx(route.stops, from),
                to: this.findIdx(route.stops, to)
            }))
            .filter(line => line.hours && (!time || this.runsAt(line.hours, time)));
        const itineraries = [...this.findDirect(lines), ...this.findTransfer(lines)];

        if (itineraries.length === 0) {
            return {
                ok: true,
                found: false,
                offline: true,
                saved_on: this.savedDay,
                message: 'لا يوجد مسار متاح في هذا الموعد بين هاتين النقطتين، حسب الخطوط المحفوظة على هاتفك.',
                itineraries: [],
                demo_trips: this.findDemo(from, to)
            };
        }

        // An unknown fare is not a cheap one
        const price = trip => trip.total_fare_ils || Infinity;
        itineraries.sort((a, b) => a.transfers - b.transfers || (price(a) === price(b) ? 0 : price(a) - price(b)));

        return {
            ok: true,
            found: true,
            offline: true,
            saved_on: this.savedDay,
            count: itineraries.length,
            ai_advice: {
                enabled: false,
                provider: 'offline_engine',
                tip: itineraries[0].transfers > 0
                    ? `الرحلة تتطلب تبديل مركبة عند ${itineraries[0].transfer_junction}. جهّز الأجرة نقداً لكل مركبة، واسأل السائق الأول عن موعد الثانية.`
                    : 'رحلة مباشرة على الخط. كن عند نقطة الركوب مبكراً، وجهّز الأجرة نقداً.'
            },
            itineraries
        };
    }

    // The first and the last trip of a day, or nothing when the vehicle doesn't run or its last trip of today has left
    hoursOn(route, day) {
        const hours = day === this.savedDay ? route.today : route.week[new Date(day).getUTCDay()];

        if (!hours) {
            return null;
        }

        const [start, end] = hours;
        const hasLeft = day === window.gazaDay() && end !== null && start <= end && window.gazaClock(Date.now()) > end;

        return hasLeft ? null : hours;
    }

    // The same as DriverRoute::runsAt on the server
    runsAt([start, end], time) {
        if (end === null) return time >= start;

        return start <= end ? time >= start && time <= end : time >= start || time <= end;
    }

    // Demo cars never mix with real trips, so they come in a list of their own, like the server's answer
    findDemo(from, to) {
        return this.demoRoutes.flatMap(car => {
            const start = this.findIdx(car.stops, from);
            const end = this.findIdx(car.stops, to);

            return start === -1 || start >= end ? [] : [{
                id: car.id,
                label: car.label,
                vehicle_type_arabic: car.vehicle_type_arabic,
                from_stop: car.stops[start].name,
                to_stop: car.stops[end].name,
                fare_ils: this.calcFare([car.stops[start], car.stops[end]])
            }];
        });
    }

    findDirect(lines) {
        return lines.flatMap(line => {
            const stops = this.ride(line, line.from, line.to);

            return !stops ? [] : [{
                id: 'direct_' + line.route.id,
                type: 'direct',
                transfers: 0,
                total_fare_ils: this.calcFare(stops),
                route_name: line.route.name,
                departure_time: line.hours[0],
                last_trip_time: line.hours[1],
                vehicle: line.route.vehicle,
                from_stop: stops[0].name,
                to_stop: stops.at(-1).name,
                stops
            }];
        });
    }

    // One change between two vehicles that run at the same time, when neither of them goes all the way
    findTransfer(lines) {
        const results = [];
        const others = lines.filter(line => !this.ride(line, line.from, line.to));

        for (const first of others.filter(line => line.from !== -1)) {
            for (const second of others.filter(line => line.to !== -1)) {
                const together = this.runsAt(first.hours, second.hours[0]) || this.runsAt(second.hours, first.hours[0]);
                const legs = first !== second && together ? this.shortestChange(first, second) : null;

                if (!legs) continue;

                const [leg1, leg2] = [this.formatLeg(first, legs[0]), this.formatLeg(second, legs[1])];

                results.push({
                    id: `transfer_${first.route.id}_${second.route.id}`,
                    type: 'one_transfer',
                    transfers: 1,
                    // With one leg unknown, so is the whole trip
                    total_fare_ils: leg1.fare_ils && leg2.fare_ils ? Math.round((leg1.fare_ils + leg2.fare_ils) * 100) / 100 : 0,
                    transfer_junction: leg1.to,
                    transfer_wait_arabic: 'مدة الانتظار غير معروفة',
                    leg_1: leg1,
                    leg_2: leg2
                });
            }
        }

        return results;
    }

    // The stops of both rides, with the change that passes the fewest stops
    shortestChange(first, second) {
        let best = null;

        first.stops.forEach((stop, index) => {
            const leg1 = this.ride(first, first.from, index);
            const leg2 = this.ride(second, second.stops.findIndex(other => other.name === stop.name), second.to);

            if (leg1 && leg2 && (!best || leg1.length + leg2.length < best[0].length + best[1].length)) {
                best = [leg1, leg2];
            }
        });

        return best;
    }

    // The stops in the order the rider passes them, or nothing when the vehicle doesn't go that way
    ride({ route, stops }, from, to) {
        if (from === -1 || to === -1 || from === to || (from > to && !route.is_two_way)) return null;

        const [first, ...others] = stops.slice(Math.min(from, to), Math.max(from, to) + 1);
        // What the way to the first stop passes lies outside the ride
        const ride = [{ ...first, closed_on_the_way: undefined }, ...others];

        return from < to ? ride : ride.reverse();
    }

    formatLeg({ route, hours }, stops) {
        return {
            route_name: route.name,
            departure_time: hours[0],
            last_trip_time: hours[1],
            from: stops[0].name,
            to: stops.at(-1).name,
            fare_ils: this.calcFare(stops),
            vehicle: route.vehicle,
            stops
        };
    }

    // A stop with exactly this name, or else one whose name looks like it
    findIdx(stops, query) {
        const names = stops.map(stop => (stop.name || '').toLowerCase());
        const exact = names.indexOf(query);

        return exact !== -1 ? exact : names.findIndex(name => name !== '' && (name.includes(query) || query.includes(name)));
    }

    // The same as SegmentFares::between on the server. 0 means that nobody knows the fare.
    calcFare(segment) {
        const fare = Math.abs(segment.at(-1).fare_from_start - segment[0].fare_from_start);
        return Number.isNaN(fare) ? 0 : Math.round(fare * 100) / 100;
    }
}

window.offlinePlanner = new OfflineTripPlanner();
