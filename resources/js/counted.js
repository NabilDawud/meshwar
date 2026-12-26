const rules = new Intl.PluralRules('ar');

/**
 * One, two, three to ten, eleven to ninety-nine, and the round hundreds each have their own form.
 */
const FORMS = {
    seats: { one: 'مقعد واحد', two: 'مقعدان', few: 'مقاعد', many: 'مقعداً', other: 'مقعد' },
    freeSeats: { one: 'مقعد واحد شاغر', two: 'مقعدان شاغران', few: 'مقاعد شاغرة', many: 'مقعداً شاغراً', other: 'مقعد شاغر' },
    riders: { one: 'راكب واحد', two: 'راكبان', few: 'ركاب', many: 'راكباً', other: 'راكب' },
    vehicles: { one: 'مركبة واحدة', two: 'مركبتان', few: 'مركبات', many: 'مركبة', other: 'مركبة' },
    stops: { one: 'محطة واحدة', two: 'محطتان', few: 'محطات', many: 'محطة', other: 'محطة' },
    routes: { one: 'مسار واحد', two: 'مساران', few: 'مسارات', many: 'مساراً', other: 'مسار' },
    trips: { one: 'رحلة واحدة', two: 'رحلتان', few: 'رحلات', many: 'رحلة', other: 'رحلة' },
    offers: { one: 'عرض واحد', two: 'عرضان', few: 'عروض', many: 'عرضاً', other: 'عرض' },
    requests: { one: 'طلب واحد', two: 'طلبان', few: 'طلبات', many: 'طلباً', other: 'طلب' },
    specialTrips: { one: 'مشوار واحد', two: 'مشواران', few: 'مشاوير', many: 'مشواراً', other: 'مشوار' },
    ratings: { one: 'تقييم واحد', two: 'تقييمان', few: 'تقييمات', many: 'تقييماً', other: 'تقييم' },
    news: { one: 'إشعار جديد', two: 'إشعاران جديدان', few: 'إشعارات جديدة', many: 'إشعاراً جديداً', other: 'إشعار جديد' },
};

/**
 * A number with the word it counts, as people say it: "مقعدان" and "5 مقاعد", never "2 مقاعد"
 */
export function counted(number, thing) {
    const form = rules.select(Number(number));

    if (form === 'one' || form === 'two') return FORMS[thing][form];

    return `${number} ${FORMS[thing][form] ?? FORMS[thing].other}`;
}
