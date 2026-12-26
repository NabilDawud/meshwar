@extends('layouts.app')

@section('content')
<div class="flex-1 flex flex-col gap-3 p-3 sm:p-4" x-data="riderHome()">
    @auth
        @if(Auth::user()->role === 'driver')
            <div class="bg-gradient-to-r from-teal-50 to-emerald-50 dark:from-slate-800 dark:to-slate-800/80 border border-teal-200 dark:border-teal-800 p-3.5 rounded-3xl flex items-center justify-between text-xs shadow-sm">
                <div class="flex items-center gap-2.5">
                    <span class="text-2xl">👨‍✈️</span>
                    <div>
                        <span class="font-bold text-slate-800 dark:text-slate-100 block">أنت مسجل حالياً في وضع السائق</span>
                        <span class="text-[11px] text-slate-500">الخريطة معروضة كمرجع لحركة الخطوط. لإدارة رحلتك وركابك تفضل إلى لوحة القيادة.</span>
                    </div>
                </div>
                <a href="{{ route('driver.dashboard') }}" class="px-3.5 py-2 bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs rounded-xl shadow-sm transition shrink-0">
                    لوحة السائق ➔
                </a>
            </div>
        @endif
    @endauth

    <!-- Top Search & Filter Bar -->
    <div class="bg-white dark:bg-slate-800 rounded-3xl p-3 sm:p-4 border border-slate-200 dark:border-slate-700 shadow-sm flex flex-col gap-2.5">
        <div class="flex items-center justify-between">
            <span class="text-xs font-black text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                <span>🔍</span>
                <span>بحث في رحلات ومركبات غزة النشطة</span>
            </span>
            <span x-show="vehicles.length > 0 || !loadProblem" class="text-[11px] font-bold text-teal-600 dark:text-teal-400" x-text="vehicles.length + ' مركبة نشطة'"></span>
        </div>

        <!-- Day Selector Pills for Advance Discovery & Booking -->
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 pt-0.5 text-xs select-none">
            <span class="text-[10px] font-bold text-slate-400 shrink-0">موعد السفر:</span>
            
            <button 
                type="button" 
                @click="selectDate(todayDate)"
                class="px-3 py-1.5 rounded-xl font-bold transition shrink-0"
                :class="selectedDate === todayDate ? 'bg-teal-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-700/60 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'"
            >
                اليوم
            </button>
            
            <button 
                type="button" 
                @click="selectDate(tomorrowDate)"
                class="px-3 py-1.5 rounded-xl font-bold transition shrink-0"
                :class="selectedDate === tomorrowDate ? 'bg-teal-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-700/60 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'"
            >
                غداً
            </button>
            
            <button 
                type="button" 
                @click="selectDate(dayAfterDate)"
                class="px-3 py-1.5 rounded-xl font-bold transition shrink-0"
                :class="selectedDate === dayAfterDate ? 'bg-teal-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-700/60 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'"
            >
                بعد غد
            </button>

            <!-- Custom Date Input -->
            <div class="flex items-center gap-1 shrink-0">
                <input 
                    type="date" 
                    :min="todayDate" 
                    :max="lastDate" 
                    x-model="selectedDate" 
                    @change="fetchVehicles(1)"
                    class="h-8 px-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-[11px] font-mono text-slate-800 dark:text-slate-200 focus:outline-none focus:border-teal-500"
                    title="اختر تاريخاً آخر"
                >
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
            <!-- From Landmark -->
            <div class="flex flex-col gap-1">
                <label class="text-[10px] font-bold text-slate-500">نقطة الانطلاق (من):</label>
                <select 
                    x-model="searchFrom" 
                    @change="fetchVehicles(1)"
                    class="h-10 px-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:border-teal-500"
                >
                    <option value="">جميع نقاط الانطلاق</option>
                    <template x-for="item in landmarks" :key="item.id">
                        <option :value="item.name_ar" x-text="stopLabel(item)"></option>
                    </template>
                </select>
            </div>

            <!-- To Landmark -->
            <div class="flex flex-col gap-1">
                <label class="text-[10px] font-bold text-slate-500">نقطة الوصول (إلى):</label>
                <select 
                    x-model="searchTo" 
                    @change="fetchVehicles(1)"
                    class="h-10 px-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:border-teal-500"
                >
                    <option value="">جميع نقاط الوصول</option>
                    <template x-for="item in landmarks" :key="item.id">
                        <option :value="item.name_ar" x-text="stopLabel(item)"></option>
                    </template>
                </select>
            </div>

            <!-- Departure Time -->
            <div class="flex flex-col gap-1">
                <label class="text-[10px] font-bold text-slate-500">الوقت التقريبي:</label>
                <div class="flex gap-1.5">
                    <input 
                        type="time" 
                        x-model="searchTime" 
                        @change="fetchVehicles(1)"
                        class="flex-1 h-10 px-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs font-mono text-slate-800 dark:text-slate-100 focus:outline-none focus:border-teal-500"
                    >
                    <button 
                        type="button" 
                        @click="resetSearch" 
                        x-show="searchFrom || searchTo || searchTime || sameDirectionOnly"
                        class="px-2.5 h-10 bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300"
                        title="إعادة ضبط"
                    >
                        ✕
                    </button>
                </div>
            </div>
        </div>

        @include('rides.near-danger-note')

        <!-- Directional Filter Toggle (Option 2) -->
        <div class="flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-700/60" x-show="searchFrom && searchTo">
            <label class="flex items-center gap-2 cursor-pointer select-none text-xs font-bold text-slate-700 dark:text-slate-300">
                <input 
                    type="checkbox" 
                    x-model="sameDirectionOnly" 
                    @change="fetchVehicles(1)"
                    class="w-4 h-4 rounded text-teal-600 focus:ring-teal-500 border-slate-300 dark:border-slate-600"
                >
                <span>نفس اتجاه رحلتي فقط</span>
            </label>
            <span class="text-[11px] text-slate-400">إخفاء المركبات التي تسير بالاتجاه المعاكس</span>
        </div>
    </div>

    <!-- Live Interactive Map of Gaza Strip -->
    <div class="relative w-full h-72 sm:h-96 rounded-3xl overflow-hidden border-2 border-slate-200 dark:border-slate-700 shadow-sm bg-slate-100 dark:bg-slate-800">
        <div id="rider-map" class="w-full h-full"></div>
        <p x-show="mapFailed" x-cloak role="status" class="absolute inset-0 flex items-center justify-center p-6 text-center text-sm font-bold text-slate-600 dark:text-slate-300">لم نتمكن من تحميل الخريطة. باقي الصفحة يعمل بدونها.</p>
        
        <!-- Live GPS & Cache Badge (demo cars never move) -->
        <div x-show="demoCars.length === 0 && !loadProblem" class="absolute top-3 start-3 bg-white/90 dark:bg-slate-900/90 backdrop-blur px-3 py-1.5 rounded-full border border-slate-200 dark:border-slate-700 text-[11px] font-bold text-slate-700 dark:text-slate-300 flex items-center gap-1.5 shadow-sm pointer-events-none">
            <span class="w-2 h-2 rounded-full bg-teal-500 animate-pulse"></span>
            <span>تحديث حي للمركبات</span>
        </div>
        <p x-show="demoCars.length > 0" x-cloak class="absolute top-3 start-3 bg-slate-600 px-3 py-1.5 rounded-full text-xs font-bold text-white pointer-events-none">سيارات تجريبية لا تتحرك</p>
    </div>

    <!-- Vehicles List / Bottom Drawer -->
    <div class="flex flex-col gap-2.5">
        <div x-show="demoCars.length === 0" class="flex items-center justify-between">
            <h2 class="font-bold text-xs sm:text-sm text-slate-700 dark:text-slate-200 flex items-center gap-1.5">
                <span>🚐</span>
                <span>المركبات العاملة على الخطوط</span>
            </h2>
            <span class="text-[11px] text-slate-400">انقر على أي مركبة لتحديد موقعها بالخريطة</span>
        </div>

        @include('layouts.load-problem', ['reload' => 'reload()'])

        <!-- Vehicle Cards Grid -->
        <div class="flex flex-col gap-3" x-show="vehicles.length > 0" id="vehicle-list-container">
            <template x-for="vehicle in vehicles" :key="vehicle.vehicle_id">
                <div 
                    @click="zoomToVehicle(vehicle)"
                    class="p-4 rounded-3xl bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 hover:border-teal-500 transition shadow-sm cursor-pointer flex flex-col gap-3"
                    :class="selectedVehicleId === vehicle.vehicle_id ? 'border-teal-600 ring-2 ring-teal-500/20' : ''"
                >
                    <!-- Header Info -->
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <!-- Recognition Photo -->
                            <div class="w-14 h-14 rounded-2xl overflow-hidden bg-slate-100 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 shrink-0">
                                <img :src="vehicle.photo" :alt="vehicle.vehicle_type_arabic" class="w-full h-full object-cover">
                            </div>

                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="font-black text-sm text-slate-800 dark:text-slate-100" x-text="vehicle.vehicle_type_arabic"></span>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-teal-100 dark:bg-teal-950 text-teal-800 dark:text-teal-300" x-text="vehicle.free_seats + ' مقاعد شاغرة'"></span>
                                </div>
                                <p class="text-xs font-bold text-slate-500 dark:text-slate-400 mt-0.5" x-text="vehicle.route_name"></p>
                                
                                <div class="flex items-center gap-2 mt-1 flex-wrap">
                                    <!-- Driver Name & License -->
                                    <span class="text-[11px] font-bold text-slate-700 dark:text-slate-300" x-text="vehicle.driver_name"></span>
                                    <span class="text-[10px] text-slate-400 font-mono" x-show="vehicle.license_plate" x-text="vehicle.license_plate"></span>

                                    <!-- Rating Badge -->
                                    <template x-if="vehicle.ratings_count > 0">
                                        <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-950/60 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 flex items-center gap-1">
                                            <span>⭐</span>
                                            <span class="font-mono font-black" x-text="vehicle.rating"></span>
                                            <span class="text-[10px] text-amber-600 dark:text-amber-400" x-text="'(' + vehicle.ratings_count + ')'"></span>
                                        </span>
                                    </template>
                                    <template x-if="vehicle.ratings_count === 0">
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 flex items-center gap-1">
                                            <span>✨</span>
                                            <span>سائق جديد</span>
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Schedule & Direction Badges -->
                        <div class="flex flex-col items-end gap-1.5 shrink-0">
                            <template x-if="vehicle.operating_window">
                                <span class="text-[11px] px-2 py-0.5 rounded-xl bg-teal-50 dark:bg-teal-950/60 border border-teal-200 dark:border-teal-800 text-teal-800 dark:text-teal-300 font-mono font-bold flex items-center gap-1">
                                    <span>⏰</span>
                                    <span x-text="[vehicle.operating_window.start_time, vehicle.operating_window.end_time].filter(Boolean).join(' - ')"></span>
                                </span>
                            </template>
                            <template x-if="vehicle.operating_window && !vehicle.operating_window.end_time">
                                <span class="text-xs text-slate-500 dark:text-slate-400">آخر رحلة: غير معروفة</span>
                            </template>
                            <template x-if="!vehicle.operating_window">
                                <span class="text-xs px-2.5 py-1 rounded-xl bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 font-mono font-bold">
                                    ⏰ <span x-text="vehicle.first_trip_time"></span>
                                </span>
                            </template>

                            <template x-if="vehicle.direction_match === 'active'">
                                <span class="text-[10px] font-black px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 flex items-center gap-1">
                                    <span>🟢</span>
                                    <span x-text="vehicle.direction_match_arabic || 'متجه لوجهتك الآن'"></span>
                                </span>
                            </template>
                            <template x-if="vehicle.direction_match === 'return_leg'">
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 dark:bg-blue-950/60 dark:text-blue-300 flex items-center gap-1">
                                    <span>🔄</span>
                                    <span x-text="vehicle.direction_match_arabic || 'على خط العودة'"></span>
                                </span>
                            </template>
                        </div>
                    </div>

                    <!-- Future Scheduled Journey or Live Recorded Position -->
                    <template x-if="vehicle.is_future_date">
                        <div class="p-2.5 rounded-2xl bg-teal-50 dark:bg-teal-950/40 border border-teal-200/80 dark:border-teal-800/60 flex items-center justify-between text-xs">
                            <div class="flex items-center gap-1.5 text-teal-800 dark:text-teal-300 font-bold">
                                <span>📅</span>
                                <span>رحلة مجدولة ليوم: <span class="font-mono" x-text="vehicle.travel_date"></span></span>
                            </div>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-lg bg-teal-100 dark:bg-teal-900/60 text-teal-800 dark:text-teal-200">
                                حجز مسبق مؤكد
                            </span>
                        </div>
                    </template>
                    <template x-if="!vehicle.is_future_date && !vehicle.is_trip_active">
                        <div class="p-2.5 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200/80 dark:border-slate-700 text-xs text-slate-700 dark:text-slate-300">
                            <span>لا توجد رحلة جارية الآن. نقطة الانطلاق:</span>
                            <span class="font-bold" x-text="vehicle.start_point"></span>
                        </div>
                    </template>
                    <template x-if="!vehicle.is_future_date && vehicle.is_trip_active">
                        <div class="p-2.5 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200/80 dark:border-slate-700 flex items-center justify-between text-xs">
                            <div class="flex items-center gap-1.5 text-slate-700 dark:text-slate-300">
                                <span class="text-base">📍</span>
                                <span>أقرب محطة:</span>
                                <span class="font-bold text-teal-700 dark:text-teal-300" x-text="vehicle.last_landmark"></span>
                            </div>
                            <div class="flex items-center gap-1 text-[11px] text-slate-500 font-bold bg-white dark:bg-slate-800 px-2 py-0.5 rounded-lg border border-slate-200 dark:border-slate-700">
                                <span>⏱️</span>
                                <span x-text="positionAge(vehicle, countAgesAt)"></span>
                            </div>
                        </div>
                    </template>

                    <!-- Stops overview -->
                    <div class="flex items-center gap-1 text-[11px] text-slate-400 overflow-x-auto pb-1">
                        <span class="font-bold shrink-0">المحطات:</span>
                        <template x-for="(stop, sIdx) in vehicle.stops" :key="sIdx">
                            <span class="shrink-0 flex items-center gap-1">
                                <span x-text="stopLabel(stop)" class="text-slate-600 dark:text-slate-300"></span>
                                <span x-show="sIdx < vehicle.stops.length - 1">←</span>
                            </span>
                        </template>
                    </div>

                    <!-- Book Seat Action (Offline & Online) -->
                    <div class="flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-700/60">
                        <div class="flex flex-col">
                            <span class="text-xs font-bold text-slate-500">
                                المقاعد الشاغرة: <span class="text-teal-600 dark:text-teal-400 font-black" x-text="vehicle.free_seats"></span>
                            </span>
                            <span class="text-[11px] font-bold text-teal-700 dark:text-teal-300 mt-0.5">
                                الأجرة لمشوارك: <b x-text="fareText(vehicle.segment_fare_ils)"></b>
                            </span>
                        </div>
                        @auth
                            @if(Auth::user()->role === 'driver')
                                <span class="text-[11px] font-bold text-teal-600 dark:text-teal-400 bg-teal-50 dark:bg-teal-950/40 px-2.5 py-1 rounded-xl border border-teal-200 dark:border-teal-800">
                                    وضع السائق
                                </span>
                            @else
                                <button 
                                    @click.stop="openBookingModal(vehicle)" 
                                    :disabled="vehicle.free_seats <= 0"
                                    class="px-4 py-2 bg-teal-600 hover:bg-teal-700 disabled:opacity-40 text-white font-bold text-xs rounded-xl shadow-sm transition active:scale-95"
                                    x-text="vehicle.is_future_date ? 'احجز مقعدك مسبقاً ➔' : 'احجز مقعدك الآن ➔'"
                                >
                                </button>
                            @endif
                        @elseif($isSavedCopy)
                            <span class="text-xs font-bold text-slate-500 dark:text-slate-400">الحجز بعد عودة الإنترنت</span>
                        @else
                            <a href="{{ route('login') }}" class="px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs rounded-xl shadow-sm transition">
                                سجل لحجز مقعد ➔
                            </a>
                        @endauth
                    </div>
                </div>
            </template>
        </div>

        <!-- Pagination Controls (Powered directly by Laravel Controller Pagination) -->
        <div x-show="pagination.last_page > 1" class="flex flex-col sm:flex-row items-center justify-between gap-3 p-3.5 bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 shadow-sm text-xs mt-1">
            <div class="text-slate-500 font-medium">
                عرض <span class="font-black text-slate-800 dark:text-slate-200 font-mono" x-text="pagination.from || 1"></span> إلى <span class="font-black text-slate-800 dark:text-slate-200 font-mono" x-text="pagination.to || vehicles.length"></span> من أصل <span class="font-black text-teal-600 dark:text-teal-400 font-mono" x-text="pagination.total"></span> مركبة
            </div>
            <div class="flex items-center gap-1.5">
                <button 
                    @click="changePage(pagination.current_page - 1)" 
                    :disabled="pagination.current_page <= 1"
                    class="px-3.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 font-bold hover:bg-slate-50 dark:hover:bg-slate-700 disabled:opacity-40 disabled:cursor-not-allowed transition"
                >
                    السابق
                </button>
                <span class="px-3 py-1 rounded-xl bg-slate-100 dark:bg-slate-700 font-bold font-mono text-teal-700 dark:text-teal-300">
                    <span x-text="pagination.current_page"></span> / <span x-text="pagination.last_page"></span>
                </span>
                <button 
                    @click="changePage(pagination.current_page + 1)" 
                    :disabled="pagination.current_page >= pagination.last_page"
                    class="px-3.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 font-bold hover:bg-slate-50 dark:hover:bg-slate-700 disabled:opacity-40 disabled:cursor-not-allowed transition"
                >
                    التالي
                </button>
            </div>
        </div>

        <!-- Skeleton Loading Cards (During initial load when no cached vehicles exist yet) -->
        <div x-show="loading && vehicles.length === 0 && demoCars.length === 0" class="flex flex-col gap-3">
            <template x-for="i in 3" :key="i">
                <div class="p-4 rounded-3xl bg-white dark:bg-slate-800 border-2 border-slate-100 dark:border-slate-700/60 shadow-sm animate-pulse flex flex-col gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-14 h-14 rounded-2xl bg-slate-200 dark:bg-slate-700 shrink-0"></div>
                        <div class="flex-1 flex flex-col gap-2">
                            <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded-lg w-28"></div>
                            <div class="h-3 bg-slate-100 dark:bg-slate-700/60 rounded-lg w-48"></div>
                        </div>
                    </div>
                    <div class="h-10 bg-slate-50 dark:bg-slate-900/60 rounded-2xl border border-slate-100 dark:border-slate-800"></div>
                </div>
            </template>
        </div>

        <!-- Empty State (Only shown when done loading and genuinely no vehicles found) -->
        <div x-show="!loading && !loadProblem && vehicles.length === 0 && demoCars.length === 0" class="p-8 rounded-3xl border-2 border-dashed border-slate-200 dark:border-slate-700 text-center flex flex-col items-center gap-2 text-xs text-slate-400">
            <span class="text-3xl">🚐</span>
            <span class="font-bold text-slate-600 dark:text-slate-300">لا توجد مركبات مطابقة للبحث حالياً</span>
            <span>جرب تغيير نقطة الانطلاق أو الوصول، أو اضغط على إلغاء التصفية.</span>
        </div>
    </div>

    @include('rider.demo-cars')

    <!-- Interactive Seat Reservation Modal -->
    <div 
        x-show="showBookingModal" 
        x-cloak
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-3 sm:p-4 bg-slate-900/60 backdrop-blur-sm"
        @keydown.escape.window="closeBookingModal()"
    >
        <div 
            class="bg-white dark:bg-slate-800 rounded-3xl max-w-md w-full p-5 shadow-2xl border border-slate-200 dark:border-slate-700 flex flex-col gap-4 text-right"
            @click.away="closeBookingModal()"
        >
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-slate-700">
                <div>
                    <h3 class="text-base font-black text-slate-800 dark:text-slate-100">تأكيد حجز مقعد</h3>
                    <span class="text-xs text-slate-400" x-text="modalVehicle?.route_name"></span>
                </div>
                <button type="button" @click="closeBookingModal()" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-700 text-slate-500 font-bold hover:bg-slate-200 transition">✕</button>
            </div>

            <!-- Vehicle & Direction Summary -->
            <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 flex items-center justify-between text-xs">
                <div class="flex items-center gap-2">
                    <span class="text-xl">🚐</span>
                    <div>
                        <span class="font-bold text-slate-800 dark:text-slate-200 block" x-text="modalVehicle?.vehicle_type_arabic"></span>
                        <div class="flex items-center gap-1.5 mt-0.5">
                            <span class="text-slate-400" x-text="modalVehicle?.driver_name"></span>
                            <template x-if="modalVehicle?.ratings_count > 0">
                                <span class="text-[10px] font-bold text-amber-600 dark:text-amber-400">
                                    ⭐ <span x-text="modalVehicle.rating"></span> (<span x-text="modalVehicle.ratings_count"></span>)
                                </span>
                            </template>
                            <template x-if="modalVehicle?.ratings_count === 0">
                                <span class="text-[10px] text-slate-400">
                                    ✨ سائق جديد
                                </span>
                            </template>
                        </div>
                    </div>
                </div>
                <span 
                    class="text-[11px] font-black px-2.5 py-1 rounded-full"
                    :class="modalVehicle?.direction_match === 'active' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300'"
                    x-text="modalVehicle?.direction_match_arabic"
                ></span>
            </div>

            <!-- Travel Date Confirmation Badge -->
            <div class="p-3 rounded-2xl bg-teal-50 dark:bg-teal-950/40 border border-teal-200 dark:border-teal-800 flex items-center justify-between text-xs">
                <div class="flex items-center gap-2">
                    <span class="text-base">📅</span>
                    <div>
                        <span class="font-bold text-teal-900 dark:text-teal-100 block">تاريخ وموعد الرحلة:</span>
                        <span class="text-xs font-mono font-bold text-teal-700 dark:text-teal-300" x-text="getFormattedDateLabel(modalTravelDate) + ' (' + modalTravelDate + ')'"></span>
                    </div>
                </div>
                <span class="text-[10px] font-bold px-2.5 py-1 rounded-full bg-teal-100 dark:bg-teal-900 text-teal-800 dark:text-teal-200" x-text="modalTravelDate === todayDate ? 'رحلة اليوم' : 'حجز مسبق مؤكد'"></span>
            </div>

            <!-- Pickup Stop Selection -->
            <div class="flex flex-col gap-1.5">
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">نقطة الركوب (الصعود):</label>
                <select 
                    x-model="modalPickup" 
                    @change="keepDropoffPossible()"
                    class="w-full h-11 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:border-teal-500"
                >
                    <template x-for="(stop, sIdx) in pickupStops()" :key="'p_' + sIdx">
                        <option :value="stop.name" :selected="stop.name === modalPickup" x-text="stopLabel(stop)"></option>
                    </template>
                </select>
            </div>

            <!-- Dropoff Stop Selection -->
            <div class="flex flex-col gap-1.5">
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">نقطة النزول (الوصول):</label>
                <select 
                    x-model="modalDropoff" 
                    class="w-full h-11 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:border-teal-500"
                >
                    <template x-for="(stop, sIdx) in dropoffStops()" :key="'d_' + sIdx">
                        <option :value="stop.name" :selected="stop.name === modalDropoff" x-text="stopLabel(stop)"></option>
                    </template>
                </select>
            </div>

            <div x-show="modalVehicle?.stops?.some(stop => stop.status === 'warning')">
                @include('rides.near-danger-note')
            </div>

            <!-- Seat Count Selector -->
            <div class="flex items-center justify-between p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700">
                <div>
                    <span class="text-xs font-bold text-slate-700 dark:text-slate-300 block">عدد المقاعد المطلوبة</span>
                    <span class="text-[10px] text-slate-400">المتاح: <b x-text="modalVehicle?.free_seats"></b> مقاعد</span>
                </div>
                <div class="flex items-center gap-2">
                    <button 
                        type="button" 
                        @click="modalSeats = Math.max(1, modalSeats - 1)"
                        class="w-8 h-8 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 font-black text-sm text-slate-700 dark:text-slate-200 hover:bg-slate-100 active:scale-95"
                    >-</button>
                    <span class="w-8 text-center font-black font-mono text-sm text-teal-600 dark:text-teal-400" x-text="modalSeats"></span>
                    <button 
                        type="button" 
                        @click="modalSeats = Math.min(modalVehicle?.free_seats || 1, modalSeats + 1)"
                        class="w-8 h-8 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 font-black text-sm text-slate-700 dark:text-slate-200 hover:bg-slate-100 active:scale-95"
                    >+</button>
                </div>
            </div>

            <!-- Total Fare Dynamic Breakdown -->
            <div class="p-3.5 rounded-2xl bg-teal-50 dark:bg-teal-950/40 border border-teal-200 dark:border-teal-800 flex items-center justify-between text-xs">
                <div class="flex items-center gap-2">
                    <span class="text-lg">💰</span>
                    <div>
                        <span class="font-bold text-teal-900 dark:text-teal-100 block">الأجرة المحسوبة للمسار:</span>
                        <span class="text-[10px] text-teal-700 dark:text-teal-300 font-mono" x-show="modalFare() > 0" x-text="fareText(modalFare()) + ' للمقعد الواحد × ' + modalSeats"></span>
                    </div>
                </div>
                <div class="text-base font-black text-teal-700 dark:text-teal-300" x-text="fareText(modalFare() * modalSeats)"></div>
            </div>

            <!-- Action Buttons -->
            <div class="grid grid-cols-2 gap-2 pt-2">
                <button 
                    type="button" 
                    @click="closeBookingModal()"
                    class="h-11 rounded-2xl border border-slate-200 dark:border-slate-700 font-bold text-xs text-slate-600 dark:text-slate-400 hover:bg-slate-50 transition"
                >
                    إلغاء
                </button>
                <button 
                    type="button" 
                    @click="confirmModalBooking()"
                    :disabled="isBookingSubmitting"
                    class="h-11 rounded-2xl bg-teal-600 hover:bg-teal-700 active:scale-95 text-white font-black text-xs shadow-md transition disabled:opacity-50 flex items-center justify-center gap-1.5"
                >
                    <span x-show="!isBookingSubmitting">تأكيد الحجز ➔</span>
                    <span x-show="isBookingSubmitting">جاري الحجز...</span>
                </button>
            </div>
        </div>
    </div>
    </div>
</div>

@push('scripts')
<script>
function riderHome() {
    // Kept out of the data that Alpine watches, because the map changes itself all the time
    let mapTools = null;
    let map = null;
    let markers = [];

    // A saved copy can be older than today, so it asks the phone. Both count days in the same time zone.
    const [today, tomorrow, dayAfter, lastDay] = @js($isSavedCopy ? null : array_map(fn (int $days): string => \App\Services\GazaTime::today()->addDays($days)->toDateString(), [0, 1, 2, \App\Models\Booking::MAX_DAYS_AHEAD]))
        ?? [0, 1, 2, @js(\App\Models\Booking::MAX_DAYS_AHEAD)].map(days => gazaDay(days));

    return {
        landmarks: [],
        vehicles: [],
        demoCars: [],
        mapPins: [],
        todayDate: today,
        tomorrowDate: tomorrow,
        dayAfterDate: dayAfter,
        lastDate: lastDay,
        selectedDate: today,
        modalTravelDate: today,
        searchFrom: '',
        searchTo: '',
        searchTime: '',
        sameDirectionOnly: false,
        selectedVehicleId: null,
        loading: true,
        loadProblem: null,
        savedAt: null,
        countAgesAt: Date.now(),
        shownSearch: null,
        listVersion: null,
        showBookingModal: false,
        modalVehicle: null,
        modalPickup: '',
        modalDropoff: '',
        modalSeats: 1,
        isBookingSubmitting: false,
        mapFailed: false,
        pagination: {
            current_page: 1,
            last_page: 1,
            total: 0,
            from: 1,
            to: 10
        },

        async init() {
            // 1. Instant Cache Hydration: Load cached first page immediately for 0ms visual delay!
            try {
                const cached = localStorage.getItem('meshwar_active_vehicles_cache');
                if (cached) {
                    const data = JSON.parse(cached);
                    this.demoCars = data.demo_vehicles ?? [];
                    this.listVersion = data.version ?? null;
                    this.savedAt = data.saved_at ?? null;
                    this.shownSearch = this.searchParams(1);
                    if (data.vehicles && data.vehicles.length > 0) {
                        this.vehicles = data.vehicles;
                        this.loading = false;
                        this.pagination = {
                            current_page: data.current_page || 1,
                            last_page: data.last_page || 1,
                            total: data.total ?? data.count,
                            from: data.from || 1,
                            to: data.to || data.count
                        };
                    }
                }
            } catch (e) {}

            // 2. Fetch fresh vehicles in parallel immediately (no blocking)
            this.refreshVehicles();

            // 3. Fetch Map Pins and Gazetteer in parallel
            this.fetchMapPins();
            this.fetchGazetteer();

            // 4. Initialize Map
            this.initMap();

            repeatEvery(30000, () => this.reload());
        },

        reload() {
            if (this.landmarks.length === 0) {
                this.fetchGazetteer();
            }

            return Promise.all([this.fetchMapPins(), this.refreshVehicles()]);
        },

        async fetchGazetteer() {
            await phoneStorage.olderStopsGone;
            const { ok, data } = await server.get('{{ route('api.gazetteer') }}');
            if (ok) {
                this.landmarks = data.landmarks;
            }
        },

        async initMap() {
            try {
                mapTools = await loadGazaMap();
            } catch (e) {
                this.mapFailed = true;
                return;
            }

            map = mapTools.gazaMap('rider-map', [34.36, 31.39]);
            this.renderVehicleMarkers();
        },

        async fetchMapPins() {
            const { ok, data } = await server.get('{{ route('api.rides.map_pins') }}');
            if (ok) {
                this.mapPins = data.pins;
                this.renderVehicleMarkers();
            }
        },

        selectDate(d) {
            this.selectedDate = d;
            this.fetchVehicles(1);
            if (this.selectedDate === this.todayDate) {
                this.fetchMapPins();
            } else {
                this.mapPins = [];
                this.renderVehicleMarkers();
            }
        },

        getFormattedDateLabel(dateStr) {
            if (!dateStr || dateStr === this.todayDate) return 'اليوم';
            if (dateStr === this.tomorrowDate) return 'غداً';
            if (dateStr === this.dayAfterDate) return 'بعد غد';
            return dateStr;
        },

        searchParams(page) {
            const params = new URLSearchParams({ page });
            if (this.selectedDate) params.append('date', this.selectedDate);
            if (this.searchFrom) params.append('from', this.searchFrom);
            if (this.searchTo) params.append('to', this.searchTo);
            if (this.searchTime) params.append('time', this.searchTime);
            if (this.sameDirectionOnly) params.append('same_direction_only', '1');

            return params.toString();
        },

        // Asks only for positions, status and free seats. The answer names another version when anything else changed.
        async refreshVehicles() {
            const page = this.pagination.current_page;
            const search = this.searchParams(page);
            if (!this.listVersion || search !== this.shownSearch) {
                return this.fetchVehicles(page);
            }

            const { ok, data, problem } = await server.get(`{{ route('api.rides.active') }}?${search}&live_only=1`);
            if (search !== this.shownSearch) return;

            if (ok && data.version !== this.listVersion) {
                return this.fetchVehicles(page);
            }

            this.loading = false;
            this.loadProblem = problem;
            this.countAgesAt = ok ? null : Date.now();
            if (ok) {
                data.vehicles.forEach((live, index) => Object.assign(this.vehicles[index], live));
                this.savedAt = Date.now();
                this.saveForNextTime();
            }
        },

        async fetchVehicles(page = 1) {
            const search = this.searchParams(page);
            this.loading = true;
            const { ok, data, problem } = await server.get(`{{ route('api.rides.active') }}?${search}`);
            this.loading = false;
            this.loadProblem = problem;
            this.countAgesAt = ok ? null : Date.now();

            if (!ok) {
                // Vehicles of another day or search must not look like the answer to this one
                if (search !== this.shownSearch) {
                    this.vehicles = [];
                    this.demoCars = [];
                    this.savedAt = null;
                    this.shownSearch = search;
                    this.renderVehicleMarkers();
                }

                return;
            }

            this.vehicles = data.vehicles;
            this.demoCars = data.demo_vehicles;
            this.listVersion = data.version;
            this.savedAt = Date.now();
            this.shownSearch = search;
            this.renderVehicleMarkers();
            this.pagination = {
                current_page: data.current_page || page,
                last_page: data.last_page || 1,
                total: data.total ?? data.count,
                from: data.from || 1,
                to: data.to || data.count
            };

            this.saveForNextTime();
        },

        // Today's first page, because the page always opens on it: at once, and also without internet
        saveForNextTime() {
            const isFirstPage = this.pagination.current_page === 1 && this.selectedDate === this.todayDate;
            if (!isFirstPage || this.searchFrom || this.searchTo || this.searchTime || this.sameDirectionOnly) return;

            try {
                localStorage.setItem('meshwar_active_vehicles_cache', JSON.stringify({
                    ...this.pagination,
                    vehicles: this.vehicles,
                    demo_vehicles: this.demoCars,
                    version: this.listVersion,
                    saved_at: this.savedAt
                }));
            } catch (e) {}
        },

        changePage(newPage) {
            if (newPage >= 1 && newPage <= this.pagination.last_page) {
                this.fetchVehicles(newPage);
                const el = document.getElementById('vehicle-list-container');
                if (el) {
                    el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        },

        renderVehicleMarkers() {
            if (!map) return;

            // Clear existing markers
            markers.forEach(m => m.remove());
            markers = [];

            // Draw pins for all active vehicles using the lightweight mapPins endpoint
            this.mapPins.forEach(pin => {
                const el = document.createElement('div');
                const isAjala = pin.vehicle_type === 'ajala';
                el.className = 'w-9 h-9 rounded-2xl flex items-center justify-center text-lg shadow-lg cursor-pointer transition transform hover:scale-110 ' + 
                    (isAjala ? 'bg-amber-500 border-2 border-white' : 'bg-teal-600 border-2 border-white');
                el.innerText = isAjala ? '🛞' : '🚐';

                // Drivers type these names, so each line is added as text and never as HTML
                const popup = document.createElement('div');
                popup.style.cssText = "direction: rtl; text-align: right; padding: 4px;";
                [
                    ['font-size: 13px; font-weight: bold;', `${pin.vehicle_type_arabic} - ${pin.free_seats} مقاعد`],
                    ['font-size: 11px; color: #475569;', pin.route_name],
                    ['font-size: 11px; color: #0d9488; font-weight: bold;', `أقرب محطة: ${pin.last_landmark}`],
                    ['font-size: 10px; color: #64748b;', `⏱️ ${pin.position_age_arabic}`]
                ].forEach(([style, text]) => {
                    const line = document.createElement('div');
                    line.style.cssText = style;
                    line.textContent = text;
                    popup.appendChild(line);
                });

                const marker = new mapTools.Marker({ element: el })
                    .setLngLat([pin.lng, pin.lat])
                    .setPopup(new mapTools.Popup({ offset: 15 }).setDOMContent(popup))
                    .addTo(map);

                el.addEventListener('click', () => {
                    this.selectedVehicleId = pin.vehicle_id;
                });

                markers.push(marker);
            });

            // A demo car stands at its first stop, and only on a map without real cars
            (this.mapPins.length === 0 ? this.demoCars : []).forEach(car => {
                const el = document.createElement('div');
                el.className = 'min-w-11 h-11 px-2 rounded-full flex items-center justify-center bg-slate-600 border-2 border-white text-white text-xs font-bold shadow-lg cursor-pointer';
                el.innerText = car.label;

                const popup = document.createElement('div');
                popup.style.cssText = "direction: rtl; text-align: right; padding: 4px; font-size: 13px; color: #334155;";
                [`${car.vehicle_type_arabic} للتجربة فقط`, car.route_name, 'لا توجد سيارة هنا، ولن تأتي.'].forEach(text => {
                    const line = document.createElement('div');
                    line.textContent = text;
                    popup.appendChild(line);
                });

                markers.push(new mapTools.Marker({ element: el })
                    .setLngLat([car.stops[0].lng, car.stops[0].lat])
                    .setPopup(new mapTools.Popup({ offset: 22 }).setDOMContent(popup))
                    .addTo(map));
            });
        },

        zoomToVehicle(vehicle) {
            this.selectedVehicleId = vehicle.vehicle_id;
            if (map && vehicle.is_trip_active) {
                map.flyTo({
                    center: [vehicle.last_longitude, vehicle.last_latitude],
                    zoom: 13,
                    essential: true
                });
            }
        },

        resetSearch() {
            this.searchFrom = '';
            this.searchTo = '';
            this.searchTime = '';
            this.sameDirectionOnly = false;
            this.selectedDate = this.todayDate;
            this.fetchVehicles(1);
            this.fetchMapPins();
        },

        openBookingModal(vehicle) {
            this.modalVehicle = vehicle;
            this.modalTravelDate = vehicle.travel_date || this.selectedDate || this.todayDate;
            this.modalSeats = 1;
            const names = vehicle.stops.map(stop => stop.name);
            this.modalPickup = names.includes(this.searchFrom) ? this.searchFrom : names[0];
            this.modalDropoff = names.includes(this.searchTo) ? this.searchTo : names.at(-1);

            // From the last stop, or to the first one, the rider goes the way back
            if (this.modalPickup === this.modalDropoff && vehicle.is_two_way) {
                if (this.searchTo) {
                    this.modalPickup = names.at(-1);
                } else {
                    this.modalDropoff = names[0];
                }
            }

            this.keepDropoffPossible();
            this.showBookingModal = true;
        },

        pickupStops() {
            const stops = this.modalVehicle?.stops ?? [];
            return this.modalVehicle?.is_two_way ? stops : stops.slice(0, -1);
        },

        dropoffStops() {
            const stops = this.modalVehicle?.stops ?? [];
            const pickup = stops.findIndex(stop => stop.name === this.modalPickup);
            return stops.filter((stop, index) => this.modalVehicle.is_two_way ? index !== pickup : index > pickup);
        },

        keepDropoffPossible() {
            if (!this.pickupStops().some(stop => stop.name === this.modalPickup)) {
                this.modalPickup = this.pickupStops()[0].name;
            }
            if (!this.dropoffStops().some(stop => stop.name === this.modalDropoff)) {
                this.modalDropoff = this.dropoffStops().at(-1).name;
            }
        },

        modalFare() {
            return fareBetween(this.modalVehicle?.stops ?? [], this.modalPickup, this.modalDropoff);
        },

        closeBookingModal() {
            this.showBookingModal = false;
            this.modalVehicle = null;
        },

        // The list goes on refreshing behind the form, so the vehicle may have moved since the form opened
        isStopStillAhead() {
            const vehicle = this.vehicles.find(({ vehicle_id }) => vehicle_id === this.modalVehicle.vehicle_id) ?? this.modalVehicle;
            const question = passedStopQuestion(vehicle, { pickup: this.modalPickup, dropoff: this.modalDropoff, day: this.modalTravelDate });

            return question === null || confirm(question);
        },

        async confirmModalBooking(bookAgain = false) {
            if (!this.modalVehicle || this.isBookingSubmitting) return;
            if (!bookAgain && !this.isStopStillAhead()) return;
            this.isBookingSubmitting = true;

            const { ok, isRefused, problem, data } = await outbox.add({
                label: 'حجز مقعد',
                details: `من ${this.modalPickup} إلى ${this.modalDropoff}، ${this.modalTravelDate}، المقاعد: ${this.modalSeats}`,
                url: '{{ route('api.bookings.store') }}',
                body: {
                    route_id: this.modalVehicle.route_id,
                    travel_date: this.modalTravelDate,
                    seats: this.modalSeats,
                    pickup_stop: this.modalPickup,
                    dropoff_stop: this.modalDropoff,
                    book_again: bookAgain
                },
                whenRefused: { text: 'اختر مركبة أخرى', url: '{{ route('home') }}' }
            });
            this.isBookingSubmitting = false;

            if (data?.already_booked) {
                if (confirm(problem + '\nهل تريد حجزاً آخر على الرحلة نفسها؟')) {
                    return this.confirmModalBooking(true);
                }

                return this.closeBookingModal();
            }

            if (isRefused) {
                alert(problem);
                this.fetchVehicles(this.pagination.current_page);
                return;
            }

            this.closeBookingModal();
            if (ok) {
                window.location.href = '{{ route('rider.bookings') }}';
            } else {
                // The waiting booking is shown at the top of the page
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }
    };
}
</script>
@endpush
@endsection
