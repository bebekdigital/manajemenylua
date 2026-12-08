<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useWebPush } from '@/Composables/useWebPush';

defineOptions({
    layout: AppLayout,
});

const {
    isSupported: isPushSupported,
    serverEnabled: isPushServerEnabled,
    isSubscribed: isPushSubscribed,
    isBusy: isPushBusy,
    isTesting: isPushTesting,
    statusMessage: pushStatusMessage,
    statusType: pushStatusType,
    enablePush,
    disablePush,
    sendTestNotification,
} = useWebPush();

const props = defineProps({
    agendas: {
        type: Array,
        default: () => [],
    },
    organizerOptions: {
        type: Array,
        default: () => [],
    },
});

const searchQuery = ref('');
const selectedCategory = ref('all');
const viewMode = ref('list'); // 'list' | 'calendar'

const now = new Date();
const activeYear = ref(now.getFullYear());
const activeMonth = ref(now.getMonth()); // 0-indexed (11 = Des)
const showAllDates = ref(false);
const selectedCalendarDate = ref('');
const showMonthPicker = ref(false);
const pickerYear = ref(now.getFullYear());

const MONTH_NAMES_FULL = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];
const MONTH_NAMES_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const WEEKDAY_LABELS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

const activeMonthLabel = computed(() => `${MONTH_NAMES_FULL[activeMonth.value]} ${activeYear.value}`);
const activeYearMonthKey = computed(() => `${activeYear.value}-${String(activeMonth.value + 1).padStart(2, '0')}`);

function shiftMonth(delta) {
    showAllDates.value = false;
    showMonthPicker.value = false;
    const next = new Date(activeYear.value, activeMonth.value + delta, 1);
    activeYear.value = next.getFullYear();
    activeMonth.value = next.getMonth();
    selectedCalendarDate.value = '';
}

function toggleMonthPicker() {
    if (!showMonthPicker.value) {
        pickerYear.value = activeYear.value;
    }
    showMonthPicker.value = !showMonthPicker.value;
}

function selectPickerMonth(monthIdx) {
    activeYear.value = pickerYear.value;
    activeMonth.value = monthIdx;
    showAllDates.value = false;
    selectedCalendarDate.value = '';
    showMonthPicker.value = false;
}

function goToTodayMonth() {
    const today = new Date();
    activeYear.value = today.getFullYear();
    activeMonth.value = today.getMonth();
    pickerYear.value = today.getFullYear();
    showAllDates.value = false;
    showMonthPicker.value = false;
    selectedCalendarDate.value = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
}

function toggleAllDates() {
    showAllDates.value = !showAllDates.value;
    if (showAllDates.value && viewMode.value === 'calendar') {
        viewMode.value = 'list';
    }
}

function switchViewMode(mode) {
    viewMode.value = mode;
    if (mode === 'calendar') {
        showAllDates.value = false;
    }
}

const agendas = ref([...(props.agendas || [])]);

watch(
    () => props.agendas,
    (val) => {
        agendas.value = [...(val || [])];
    }
);

function getRequestHeaders() {
    const headers = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (match?.[1]) {
        headers['X-XSRF-TOKEN'] = decodeURIComponent(match[1]);
    }
    return headers;
}

const isSaving = ref(false);
const isDeleting = ref(false);

const categories = ['Rapat', 'Akademik', 'Deadline', 'Kegiatan Yayasan', 'Libur & Cuti'];

function dateFallsInRange(dateKey, item) {
    const start = String(item.date || '');
    const end = String(item.end_date || item.date || '');
    if (!start) return false;
    return dateKey >= start && dateKey <= end;
}

function monthOverlapsItem(year, monthIdx, item) {
    const start = String(item.date || '');
    const end = String(item.end_date || item.date || '');
    if (!start) return false;
    const mm = String(monthIdx + 1).padStart(2, '0');
    const lastDay = String(new Date(year, monthIdx + 1, 0).getDate()).padStart(2, '0');
    const monthStart = `${year}-${mm}-01`;
    const monthEnd = `${year}-${mm}-${lastDay}`;
    return start <= monthEnd && end >= monthStart;
}

function formatDateRangeLabel(item) {
    if (!item.end_date || item.end_date === item.date) return '';
    const s = new Date(item.date);
    const e = new Date(item.end_date);
    const sDay = String(s.getDate()).padStart(2, '0');
    const eDay = String(e.getDate()).padStart(2, '0');
    const sMonth = MONTH_NAMES_SHORT[s.getMonth()];
    const eMonth = MONTH_NAMES_SHORT[e.getMonth()];
    if (s.getFullYear() === e.getFullYear() && s.getMonth() === e.getMonth()) {
        return `${sDay} - ${eDay} ${sMonth} ${s.getFullYear()}`;
    }
    return `${sDay} ${sMonth} ${s.getFullYear()} - ${eDay} ${eMonth} ${e.getFullYear()}`;
}

const filteredAgendas = computed(() => {
    return agendas.value.filter((item) => {
        const query = searchQuery.value.toLowerCase().trim();
        const matchesQuery =
            !query ||
            item.title.toLowerCase().includes(query) ||
            item.location.toLowerCase().includes(query) ||
            item.organizer.toLowerCase().includes(query) ||
            item.description.toLowerCase().includes(query);

        const matchesCategory =
            selectedCategory.value === 'all' || item.category === selectedCategory.value;

        const matchesMonth =
            showAllDates.value || monthOverlapsItem(activeYear.value, activeMonth.value, item);

        return matchesQuery && matchesCategory && matchesMonth;
    });
});

const calendarDays = computed(() => {
    const year = activeYear.value;
    const month = activeMonth.value;
    const firstDay = new Date(year, month, 1);
    const lastDate = new Date(year, month + 1, 0).getDate();
    // Monday = 0 ... Sunday = 6
    const startOffset = (firstDay.getDay() + 6) % 7;

    const today = new Date();
    const todayKey = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;

    const cells = [];
    for (let i = 0; i < startOffset; i++) {
        cells.push({ isEmpty: true, key: `empty-start-${i}` });
    }

    for (let day = 1; day <= lastDate; day++) {
        const dateKey = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        const dayAgendas = filteredAgendas.value.filter((a) => dateFallsInRange(dateKey, a));
        cells.push({
            isEmpty: false,
            key: dateKey,
            day,
            dateKey,
            isToday: dateKey === todayKey,
            agendas: dayAgendas,
        });
    }

    const remainder = cells.length % 7;
    if (remainder !== 0) {
        for (let i = 0; i < 7 - remainder; i++) {
            cells.push({ isEmpty: true, key: `empty-end-${i}` });
        }
    }

    return cells;
});

const calendarSelectedDayAgendas = computed(() => {
    if (!selectedCalendarDate.value) return filteredAgendas.value;
    return filteredAgendas.value.filter((a) => dateFallsInRange(selectedCalendarDate.value, a));
});

const CATEGORY_BADGE_MAP = {
    Rapat: 'bg-blue-50 text-blue-800 border-blue-200',
    Akademik: 'bg-emerald-50 text-emerald-800 border-emerald-200',
    Deadline: 'bg-orange-50 text-orange-800 border-orange-200',
    'Kegiatan Yayasan': 'bg-purple-50 text-purple-800 border-purple-200',
    'Libur & Cuti': 'bg-rose-50 text-rose-800 border-rose-200',
};

let agendaRowUid = 1;
const showAddModal = ref(false);
const modalError = ref('');
const editingAgendaId = ref(null);
const deletingAgenda = ref(null);

function isoToIdDate(iso) {
    const m = String(iso || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!m) return '';
    return `${m[3]}/${m[2]}/${m[1]}`;
}

function idDateToIso(str) {
    const m = String(str || '').trim().match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (!m) return '';
    const dd = Number(m[1]);
    const mm = Number(m[2]);
    const yyyy = Number(m[3]);
    const dt = new Date(yyyy, mm - 1, dd);
    if (dt.getFullYear() !== yyyy || dt.getMonth() !== mm - 1 || dt.getDate() !== dd) {
        return '';
    }
    return `${m[3]}-${m[2]}-${m[1]}`;
}

function formatAutoDateTyping(val) {
    const digits = String(val || '').replace(/\D/g, '').slice(0, 8);
    if (digits.length <= 2) return digits;
    if (digits.length <= 4) return `${digits.slice(0, 2)}/${digits.slice(2)}`;
    return `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
}

function onDateTextInput(row, field, rawVal) {
    const formatted = rawVal.includes('/') ? rawVal.slice(0, 10) : formatAutoDateTyping(rawVal);
    row[`${field}_display`] = formatted;
    if (formatted.trim() === '') {
        row[field] = '';
        return;
    }
    const iso = idDateToIso(formatted);
    if (iso) {
        row[field] = iso;
    }
}

function onNativeDatePicked(row, field, isoVal) {
    row[field] = isoVal || '';
    row[`${field}_display`] = isoToIdDate(isoVal);
}

function triggerDatePicker(event) {
    const input = event.currentTarget?.parentElement?.querySelector('input[type="date"]');
    if (!input) return;
    if (typeof input.showPicker === 'function') {
        input.showPicker();
    } else {
        input.click();
    }
}

function normalizeWibTime(row, field) {
    const raw = String(row[field] || '').trim();
    if (!raw) return;
    const digits = raw.replace(/\D/g, '');
    if (digits.length === 4) {
        const hh = digits.slice(0, 2);
        const mm = digits.slice(2, 4);
        if (Number(hh) <= 23 && Number(mm) <= 59) {
            row[field] = `${hh}:${mm}`;
            return;
        }
    }
    const colon = raw.match(/^(\d{1,2})[:.](\d{1,2})$/);
    if (colon) {
        const hh = String(colon[1]).padStart(2, '0');
        const mm = String(colon[2]).padStart(2, '0');
        if (Number(hh) <= 23 && Number(mm) <= 59) {
            row[field] = `${hh}:${mm}`;
        }
    }
}

const WIB_TIME_OPTIONS = [
    '06:00', '06:30', '07:00', '07:30', '08:00', '08:30', '09:00', '09:30',
    '10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00', '13:30',
    '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '18:00',
    '19:00', '20:00', '21:00', '23:59',
];

function createBlankAgendaRow(dateStr = '') {
    const initDate = dateStr || `${activeYearMonthKey.value}-01`;
    return {
        _key: `draft-${agendaRowUid++}`,
        title: '',
        category: 'Rapat',
        date: initDate,
        date_display: isoToIdDate(initDate),
        end_date: '',
        end_date_display: '',
        is_full_day: false,
        time_start: '',
        time_end: '',
        location: '',
        organizer: props.organizerOptions?.[0] || 'Yayasan Li Ulil Albab',
        description: '',
    };
}

const newAgendaRows = ref([createBlankAgendaRow()]);

function parseTimeRangeFromLabel(timeStr) {
    const raw = String(timeStr || '').trim();
    if (!raw || /1 hari penuh|sepanjang hari/i.test(raw)) {
        return { is_full_day: true, time_start: '', time_end: '' };
    }
    const match = raw.match(/(\d{2}:\d{2})(?:\s*-\s*(\d{2}:\d{2}))?/);
    if (match) {
        return {
            is_full_day: false,
            time_start: match[1] || '',
            time_end: match[2] || '',
        };
    }
    return { is_full_day: false, time_start: '', time_end: '' };
}

function openAddModalWithDate(dateStr = '') {
    const defaultDate = dateStr || `${activeYearMonthKey.value}-01`;
    editingAgendaId.value = null;
    modalError.value = '';
    newAgendaRows.value = [createBlankAgendaRow(defaultDate)];
    showAddModal.value = true;
}

function openEditAgendaModal(item) {
    editingAgendaId.value = item.id;
    modalError.value = '';
    const parsedTime = parseTimeRangeFromLabel(item.time);
    const endDate = item.end_date && item.end_date !== item.date ? item.end_date : '';
    newAgendaRows.value = [{
        _key: `edit-${item.id}`,
        title: item.title || '',
        category: item.category || 'Rapat',
        date: item.date || '',
        date_display: isoToIdDate(item.date || ''),
        end_date: endDate,
        end_date_display: isoToIdDate(endDate),
        is_full_day: parsedTime.is_full_day,
        time_start: parsedTime.time_start,
        time_end: parsedTime.time_end,
        location: item.location || '',
        organizer: item.organizer || props.organizerOptions?.[0] || 'Yayasan Li Ulil Albab',
        description: item.description && item.description !== '-' ? item.description : '',
    }];
    showAddModal.value = true;
}

function confirmDeleteAgenda(item) {
    deletingAgenda.value = item;
}

async function executeDeleteAgenda() {
    if (!deletingAgenda.value || isDeleting.value) return;
    isDeleting.value = true;
    try {
        const res = await fetch(`/agenda/${deletingAgenda.value.id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: getRequestHeaders(),
        });
        if (res.ok) {
            agendas.value = agendas.value.filter((a) => a.id !== deletingAgenda.value.id);
            deletingAgenda.value = null;
        }
    } finally {
        isDeleting.value = false;
    }
}

function addAgendaDraftRow() {
    const lastDate = newAgendaRows.value[newAgendaRows.value.length - 1]?.date || `${activeYearMonthKey.value}-01`;
    newAgendaRows.value.push(createBlankAgendaRow(lastDate));
    modalError.value = '';
}

function removeAgendaDraftRow(key) {
    if (newAgendaRows.value.length <= 1) return;
    newAgendaRows.value = newAgendaRows.value.filter((row) => row._key !== key);
    modalError.value = '';
}

function formatDraftTimeLabel(row) {
    if (row.is_full_day) return '1 Hari Penuh';
    const start = String(row.time_start || '').trim();
    const end = String(row.time_end || '').trim();
    if (start && end) return `${start} - ${end} WIB`;
    if (start) return `${start} - Selesai WIB`;
    return '1 Hari Penuh';
}

async function handleSaveAgenda() {
    if (isSaving.value) return;
    modalError.value = '';
    const timePattern = /^([01]\d|2[0-3]):[0-5]\d$/;

    for (let i = 0; i < newAgendaRows.value.length; i++) {
        const row = newAgendaRows.value[i];
        const startIso = row.date_display ? idDateToIso(row.date_display) : row.date;
        const endIso = row.end_date_display ? idDateToIso(row.end_date_display) : '';

        if (!String(row.title || '').trim() || !startIso) {
            modalError.value = `Agenda #${i + 1} wajib diisi Judul Agenda dan Tanggal Mulai (format DD/MM/YYYY).`;
            return;
        }
        if (row.end_date_display && !endIso) {
            modalError.value = `Tanggal Selesai Agenda #${i + 1} harus berformat DD/MM/YYYY.`;
            return;
        }
        row.date = startIso;
        row.end_date = endIso;

        if (row.end_date && row.end_date < row.date) {
            modalError.value = `Tanggal Selesai Agenda #${i + 1} tidak boleh lebih awal dari Tanggal Mulai.`;
            return;
        }
        if (!row.is_full_day) {
            normalizeWibTime(row, 'time_start');
            normalizeWibTime(row, 'time_end');
            if (row.time_start && !timePattern.test(row.time_start)) {
                modalError.value = `Jam Mulai Agenda #${i + 1} harus berformat 24 jam (contoh 07:00).`;
                return;
            }
            if (row.time_end && !timePattern.test(row.time_end)) {
                modalError.value = `Jam Selesai Agenda #${i + 1} harus berformat 24 jam (contoh 12:00).`;
                return;
            }
            if (row.time_start && row.time_end && row.time_end < row.time_start) {
                modalError.value = `Jam Selesai Agenda #${i + 1} tidak boleh lebih awal dari Jam Mulai.`;
                return;
            }
        }
    }

    isSaving.value = true;
    try {
        if (editingAgendaId.value !== null) {
            const row = newAgendaRows.value[0];
            const res = await fetch(`/agenda/${editingAgendaId.value}`, {
                method: 'PUT',
                credentials: 'same-origin',
                headers: getRequestHeaders(),
                body: JSON.stringify({
                    title: row.title.trim(),
                    category: row.category,
                    date: row.date,
                    end_date: row.end_date || row.date,
                    is_full_day: Boolean(row.is_full_day),
                    time_start: row.is_full_day ? null : (row.time_start || null),
                    time_end: row.is_full_day ? null : (row.time_end || null),
                    location: row.location.trim(),
                    organizer: String(row.organizer || '').trim(),
                    description: row.description.trim(),
                }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data?.agenda) {
                modalError.value = data?.message || 'Gagal menyimpan perubahan agenda.';
                return;
            }
            const targetIdx = agendas.value.findIndex((a) => a.id === editingAgendaId.value);
            if (targetIdx !== -1) {
                agendas.value[targetIdx] = data.agenda;
            }
            const d = new Date(data.agenda.date);
            activeYear.value = d.getFullYear();
            activeMonth.value = d.getMonth();
            showAllDates.value = false;
            selectedCalendarDate.value = data.agenda.date;
        } else {
            const payloadItems = newAgendaRows.value.map((row) => ({
                title: row.title.trim(),
                category: row.category,
                date: row.date,
                end_date: row.end_date || row.date,
                is_full_day: Boolean(row.is_full_day),
                time_start: row.is_full_day ? null : (row.time_start || null),
                time_end: row.is_full_day ? null : (row.time_end || null),
                location: row.location.trim(),
                organizer: String(row.organizer || '').trim(),
                description: row.description.trim(),
            }));

            const res = await fetch('/agenda', {
                method: 'POST',
                credentials: 'same-origin',
                headers: getRequestHeaders(),
                body: JSON.stringify({ items: payloadItems }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !Array.isArray(data?.agendas)) {
                modalError.value = data?.message || 'Gagal menyimpan agenda baru.';
                return;
            }
            agendas.value.unshift(...data.agendas);

            if (data.agendas.length > 0) {
                const firstDate = new Date(data.agendas[0].date);
                activeYear.value = firstDate.getFullYear();
                activeMonth.value = firstDate.getMonth();
                showAllDates.value = false;
                selectedCalendarDate.value = data.agendas.length === 1 ? data.agendas[0].date : '';
            }
        }

        editingAgendaId.value = null;
        showAddModal.value = false;
        newAgendaRows.value = [createBlankAgendaRow()];
    } catch {
        modalError.value = 'Koneksi terputus saat menyimpan agenda. Silakan coba lagi.';
    } finally {
        isSaving.value = false;
    }
}
</script>

<template>
    <Head title="Agenda Kegiatan - Yayasan Li Ulil Albab" />

    <div class="p-4 md:p-margin-desktop max-w-7xl mx-auto space-y-5">
        <!-- Mobile Compact Title Row (tanpa TopNav mobile seperti submenu lain) -->
        <div class="md:hidden flex items-center justify-between gap-3 pt-4">
            <div class="min-w-0">
                <h1 class="text-xl font-extrabold text-slate-900 tracking-tight truncate">Agenda Kegiatan</h1>
                <p class="text-[11px] text-slate-500 font-medium truncate">Kalender &amp; jadwal kegiatan Yayasan</p>
            </div>
            <button
                type="button"
                @click="openAddModalWithDate(selectedCalendarDate)"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs shadow-xs cursor-pointer shrink-0"
            >
                <span class="material-symbols-outlined text-[16px]">add_circle</span>
                <span>Tambah</span>
            </button>
        </div>

        <!-- Desktop Header Banner -->
        <div class="hidden md:block bg-gradient-to-r from-emerald-900 via-emerald-800 to-teal-900 rounded-3xl p-6 sm:p-8 text-white shadow-lg relative overflow-hidden">
            <div class="absolute -right-10 -bottom-10 w-64 h-64 bg-emerald-700/30 rounded-full blur-3xl pointer-events-none"></div>
            <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-2">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 backdrop-blur-xs border border-white/20 text-xs font-semibold text-emerald-200">
                        <span class="material-symbols-outlined text-[16px]">calendar_month</span>
                        <span>Kalender & Kegiatan Yayasan</span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight">Agenda Kegiatan</h1>
                    <p class="text-emerald-100 text-sm sm:text-base max-w-2xl">
                        Jadwal kegiatan akademik, rapat koordinasi, evaluasi kinerja, dan kalender penting Yayasan Li Ulil Albab.
                    </p>
                </div>

                <!-- Add Agenda Action -->
                <div class="shrink-0 self-start md:self-auto">
                    <button
                        type="button"
                        @click="openAddModalWithDate(selectedCalendarDate)"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-amber-400 hover:bg-amber-300 text-emerald-950 font-bold text-xs sm:text-sm shadow-md transition-all active:scale-95 cursor-pointer"
                    >
                        <span class="material-symbols-outlined text-[18px]">add_circle</span>
                        <span>Tambah Agenda</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Filter, Date Navigator & View Switcher Toolbar -->
        <div class="bg-white rounded-2xl border border-slate-200/90 p-3.5 sm:p-4 shadow-2xs space-y-3">
            <!-- Web Push Notification Bar -->
            <div
                v-if="isPushSupported && isPushServerEnabled"
                class="flex flex-wrap items-center justify-between gap-2 pb-2.5 border-b border-slate-100"
            >
                <div class="flex items-center gap-2 text-[11px] sm:text-xs text-slate-600 min-w-0">
                    <span class="material-symbols-outlined text-[17px] text-emerald-700 shrink-0">notifications_active</span>
                    <span class="truncate">Pengingat otomatis <strong>30 menit sebelum agenda</strong> dimulai</span>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    <button
                        v-if="!isPushSubscribed"
                        type="button"
                        :disabled="isPushBusy"
                        @click="enablePush"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-900 hover:bg-emerald-800 disabled:opacity-60 text-yellow-200 text-[11px] font-bold cursor-pointer transition-colors"
                    >
                        <span class="material-symbols-outlined text-[15px]">notifications</span>
                        <span>{{ isPushBusy ? 'Mengaktifkan...' : 'Aktifkan Notif' }}</span>
                    </button>
                    <template v-else>
                        <button
                            type="button"
                            :disabled="isPushTesting"
                            @click="sendTestNotification"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-amber-50 hover:bg-amber-100 border border-amber-200 text-amber-900 text-[11px] font-bold cursor-pointer disabled:opacity-60"
                        >
                            <span class="material-symbols-outlined text-[14px]">send</span>
                            <span>{{ isPushTesting ? 'Mengirim...' : 'Tes Notif' }}</span>
                        </button>
                        <button
                            type="button"
                            :disabled="isPushBusy"
                            @click="disablePush"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-rose-50 border border-emerald-200 hover:border-rose-200 text-emerald-800 hover:text-rose-700 text-[11px] font-bold cursor-pointer transition-colors"
                            title="Klik untuk menonaktifkan notifikasi di perangkat ini"
                        >
                            <span class="material-symbols-outlined text-[14px]">check_circle</span>
                            <span>{{ isPushBusy ? '...' : 'Notif Aktif' }}</span>
                        </button>
                    </template>
                </div>
            </div>

            <div
                v-if="pushStatusMessage"
                :class="[
                    'px-3 py-2 rounded-xl text-[11.5px] font-semibold border',
                    pushStatusType === 'error'
                        ? 'bg-rose-50 border-rose-200 text-rose-800'
                        : 'bg-emerald-50 border-emerald-200 text-emerald-900',
                ]"
            >
                {{ pushStatusMessage }}
            </div>

            <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
                <!-- Search -->
                <div class="relative flex-1 min-w-0">
                    <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-[19px]">
                        search
                    </span>
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari judul agenda, lokasi, atau penyelenggara..."
                        class="w-full pl-10 pr-8 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:bg-white transition-all"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        @click="searchQuery = ''"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 text-xs font-semibold cursor-pointer"
                    >
                        ✕
                    </button>
                </div>

                <!-- Controls Row: Date Arrow Navigator + Category Dropdown + View Mode Icon Toggle -->
                <div class="flex flex-wrap items-center gap-2 sm:gap-2.5">
                    <!-- Date Arrow Navigator (< Bulan Tahun >) + Month Picker Popover -->
                    <div class="relative">
                        <div class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-50 p-1 gap-1">
                            <button
                                type="button"
                                @click="shiftMonth(-1)"
                                class="w-8 h-8 rounded-lg bg-white hover:bg-emerald-50 border border-slate-200 text-slate-700 hover:text-emerald-900 flex items-center justify-center cursor-pointer transition-colors"
                                title="Bulan Sebelumnya"
                                aria-label="Bulan Sebelumnya"
                            >
                                <span class="material-symbols-outlined text-[18px]">chevron_left</span>
                            </button>
                            <button
                                type="button"
                                @click="toggleMonthPicker"
                                class="px-2.5 h-8 rounded-lg text-xs font-extrabold text-slate-800 hover:bg-white transition-colors cursor-pointer whitespace-nowrap min-w-[120px] inline-flex items-center justify-center gap-1"
                                title="Klik untuk memilih bulan tertentu"
                            >
                                <span>{{ showAllDates ? 'Semua Tanggal' : activeMonthLabel }}</span>
                                <span class="material-symbols-outlined text-[15px] text-slate-500">expand_more</span>
                            </button>
                            <button
                                type="button"
                                @click="shiftMonth(1)"
                                class="w-8 h-8 rounded-lg bg-white hover:bg-emerald-50 border border-slate-200 text-slate-700 hover:text-emerald-900 flex items-center justify-center cursor-pointer transition-colors"
                                title="Bulan Berikutnya"
                                aria-label="Bulan Berikutnya"
                            >
                                <span class="material-symbols-outlined text-[18px]">chevron_right</span>
                            </button>
                        </div>

                        <!-- Backdrop for Month Picker -->
                        <div
                            v-if="showMonthPicker"
                            class="fixed inset-0 z-30"
                            @click="showMonthPicker = false"
                        ></div>

                        <!-- Month Picker Popover -->
                        <div
                            v-if="showMonthPicker"
                            class="absolute left-0 top-full mt-2 z-40 w-64 rounded-2xl bg-white border border-slate-200 shadow-xl p-3 space-y-2.5"
                        >
                            <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-100">
                                <button
                                    type="button"
                                    @click="pickerYear -= 1"
                                    class="w-7 h-7 rounded-lg hover:bg-slate-100 text-slate-600 flex items-center justify-center cursor-pointer"
                                    title="Tahun Sebelumnya"
                                >
                                    <span class="material-symbols-outlined text-[18px]">chevron_left</span>
                                </button>
                                <span class="text-xs font-extrabold text-slate-900">{{ pickerYear }}</span>
                                <button
                                    type="button"
                                    @click="pickerYear += 1"
                                    class="w-7 h-7 rounded-lg hover:bg-slate-100 text-slate-600 flex items-center justify-center cursor-pointer"
                                    title="Tahun Berikutnya"
                                >
                                    <span class="material-symbols-outlined text-[18px]">chevron_right</span>
                                </button>
                            </div>

                            <div class="grid grid-cols-3 gap-1.5">
                                <button
                                    v-for="(mName, mIdx) in MONTH_NAMES_SHORT"
                                    :key="mName"
                                    type="button"
                                    @click="selectPickerMonth(mIdx)"
                                    :class="[
                                        'py-1.5 rounded-xl text-xs font-bold transition-colors cursor-pointer',
                                        !showAllDates && activeYear === pickerYear && activeMonth === mIdx
                                            ? 'bg-emerald-900 text-yellow-200 shadow-2xs'
                                            : 'bg-slate-50 hover:bg-emerald-50 text-slate-700 hover:text-emerald-900',
                                    ]"
                                >
                                    {{ mName }}
                                </button>
                            </div>

                            <div class="pt-1 border-t border-slate-100 flex items-center justify-between">
                                <button
                                    type="button"
                                    @click="goToTodayMonth"
                                    class="text-[11px] font-bold text-emerald-800 hover:underline cursor-pointer"
                                >
                                    Bulan Ini
                                </button>
                                <button
                                    type="button"
                                    @click="showMonthPicker = false"
                                    class="text-[11px] font-semibold text-slate-500 hover:text-slate-700 cursor-pointer"
                                >
                                    Tutup
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Toggle Semua Bulan (List mode) -->
                    <button
                        v-if="viewMode === 'list'"
                        type="button"
                        @click="toggleAllDates"
                        :class="[
                            'px-3 h-[42px] rounded-xl border text-xs font-bold transition-colors cursor-pointer whitespace-nowrap',
                            showAllDates
                                ? 'bg-emerald-900 border-emerald-900 text-yellow-200'
                                : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                        ]"
                    >
                        Semua
                    </button>

                    <!-- Category Dropdown -->
                    <select
                        v-model="selectedCategory"
                        aria-label="Filter Kategori Agenda"
                        class="h-[42px] px-2.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-white text-[11px] sm:text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 cursor-pointer flex-1 sm:flex-initial min-w-[125px]"
                    >
                        <option value="all">Semua Kategori</option>
                        <option v-for="cat in categories" :key="cat" :value="cat">
                            {{ cat }}
                        </option>
                    </select>

                    <!-- View Mode Switcher (Daftar / Kalender - Icon Only) -->
                    <div class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-50 p-1 gap-1 shrink-0 ml-auto sm:ml-0">
                        <button
                            type="button"
                            @click="switchViewMode('list')"
                            :class="[
                                'w-8 h-8 rounded-lg flex items-center justify-center transition-all cursor-pointer',
                                viewMode === 'list'
                                    ? 'bg-emerald-900 text-yellow-200 shadow-2xs'
                                    : 'text-slate-500 hover:text-slate-900 hover:bg-white',
                            ]"
                            title="Tampilan Daftar"
                            aria-label="Tampilan Daftar"
                        >
                            <span class="material-symbols-outlined text-[19px]">view_list</span>
                        </button>
                        <button
                            type="button"
                            @click="switchViewMode('calendar')"
                            :class="[
                                'w-8 h-8 rounded-lg flex items-center justify-center transition-all cursor-pointer',
                                viewMode === 'calendar'
                                    ? 'bg-emerald-900 text-yellow-200 shadow-2xs'
                                    : 'text-slate-500 hover:text-slate-900 hover:bg-white',
                            ]"
                            title="Tampilan Kalender"
                            aria-label="Tampilan Kalender"
                        >
                            <span class="material-symbols-outlined text-[19px]">calendar_month</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- VIEW 1: CALENDAR GRID -->
        <div v-if="viewMode === 'calendar'" class="space-y-4">
            <div class="bg-white rounded-2xl border-[1.5px] border-slate-300/85 shadow-xs overflow-hidden">
                <!-- Weekday Header -->
                <div class="grid grid-cols-7 bg-slate-50 border-b border-slate-200">
                    <div
                        v-for="(wd, idx) in WEEKDAY_LABELS"
                        :key="wd"
                        :class="[
                            'py-2.5 text-center text-[11px] font-extrabold uppercase tracking-wider',
                            idx >= 5 ? 'text-rose-600' : 'text-slate-600',
                        ]"
                    >
                        {{ wd }}
                    </div>
                </div>

                <!-- Days Grid -->
                <div class="grid grid-cols-7 divide-x divide-y divide-slate-100">
                    <div
                        v-for="cell in calendarDays"
                        :key="cell.key"
                        @click="!cell.isEmpty && (selectedCalendarDate = selectedCalendarDate === cell.dateKey ? '' : cell.dateKey)"
                        :class="[
                            'min-h-[68px] sm:min-h-[104px] p-1.5 sm:p-2 transition-colors relative',
                            cell.isEmpty ? 'bg-slate-50/50' : 'cursor-pointer hover:bg-emerald-50/40',
                            !cell.isEmpty && selectedCalendarDate === cell.dateKey ? 'bg-emerald-50/80 ring-2 ring-inset ring-emerald-700' : '',
                        ]"
                    >
                        <template v-if="!cell.isEmpty">
                            <div class="flex items-center justify-between gap-1">
                                <span
                                    :class="[
                                        'w-6 h-6 rounded-full text-[11px] sm:text-xs font-extrabold flex items-center justify-center',
                                        cell.isToday
                                            ? 'bg-emerald-900 text-yellow-200'
                                            : 'text-slate-700',
                                    ]"
                                >
                                    {{ cell.day }}
                                </span>
                                <span
                                    v-if="cell.agendas.length > 0"
                                    class="sm:hidden px-1.5 py-0.5 rounded-full bg-emerald-100 text-emerald-900 text-[9px] font-extrabold leading-none"
                                >
                                    {{ cell.agendas.length }}
                                </span>
                            </div>

                            <!-- Desktop event pills -->
                            <div class="hidden sm:block mt-1 space-y-1">
                                <div
                                    v-for="ev in cell.agendas.slice(0, 2)"
                                    :key="ev.id"
                                    :class="['px-1.5 py-0.5 rounded-md text-[10px] font-bold border truncate', ev.badgeClass]"
                                    :title="`${ev.title} (${ev.time})`"
                                >
                                    {{ ev.title }}
                                </div>
                                <div
                                    v-if="cell.agendas.length > 2"
                                    class="text-[10px] font-bold text-emerald-800 px-1"
                                >
                                    +{{ cell.agendas.length - 2 }} lagi
                                </div>
                            </div>

                            <!-- Mobile dots -->
                            <div v-if="cell.agendas.length > 0" class="sm:hidden flex flex-wrap gap-1 mt-1.5">
                                <span
                                    v-for="ev in cell.agendas.slice(0, 3)"
                                    :key="`dot-${ev.id}`"
                                    class="w-1.5 h-1.5 rounded-full bg-emerald-700"
                                ></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Selected Date / Month Agendas below calendar -->
            <div class="space-y-2.5">
                <div class="flex items-center justify-between gap-2 px-1">
                    <h2 class="text-xs sm:text-sm font-extrabold text-slate-800">
                        <template v-if="selectedCalendarDate">
                            Agenda Tanggal {{ isoToIdDate(selectedCalendarDate) }}
                        </template>
                        <template v-else>
                            Daftar Agenda Bulan {{ activeMonthLabel }} ({{ calendarSelectedDayAgendas.length }})
                        </template>
                    </h2>
                    <button
                        v-if="selectedCalendarDate"
                        type="button"
                        @click="selectedCalendarDate = ''"
                        class="text-[11px] font-bold text-emerald-800 hover:underline cursor-pointer"
                    >
                        Tampilkan Sebulan
                    </button>
                </div>

                <div v-if="calendarSelectedDayAgendas.length > 0" class="space-y-3">
                    <div
                        v-for="item in calendarSelectedDayAgendas"
                        :key="`cal-item-${item.id}`"
                        class="bg-white rounded-2xl border-[1.5px] border-slate-300/85 p-4 shadow-xs flex items-start gap-3.5"
                    >
                        <div class="flex flex-col items-center justify-center w-14 h-14 rounded-2xl bg-gradient-to-br from-emerald-50 to-amber-50/70 border border-emerald-200 text-center shrink-0">
                            <span class="text-[9.5px] font-bold text-amber-600 uppercase">{{ item.month }}</span>
                            <span class="text-xl font-black text-slate-900 leading-none">{{ item.day }}</span>
                        </div>
                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-center gap-2 flex-wrap min-w-0">
                                    <span :class="['px-2 py-0.5 rounded-lg text-[10.5px] font-bold border', item.badgeClass]">
                                        {{ item.category }}
                                    </span>
                                    <h3 class="text-sm font-bold text-slate-900">{{ item.title }}</h3>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <button
                                        type="button"
                                        @click="openEditAgendaModal(item)"
                                        class="w-7 h-7 rounded-lg border border-slate-200 hover:border-emerald-300 hover:bg-emerald-50 text-slate-500 hover:text-emerald-800 inline-flex items-center justify-center cursor-pointer"
                                        title="Edit Agenda"
                                    >
                                        <span class="material-symbols-outlined text-[15px]">edit</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="confirmDeleteAgenda(item)"
                                        class="w-7 h-7 rounded-lg border border-slate-200 hover:border-rose-300 hover:bg-rose-50 text-slate-500 hover:text-rose-700 inline-flex items-center justify-center cursor-pointer"
                                        title="Hapus Agenda"
                                    >
                                        <span class="material-symbols-outlined text-[15px]">delete</span>
                                    </button>
                                </div>
                            </div>
                            <p class="text-xs text-slate-500">
                                <span v-if="formatDateRangeLabel(item)" class="font-semibold text-emerald-800">{{ formatDateRangeLabel(item) }} • </span>
                                {{ item.time }} • {{ item.location }}
                            </p>
                        </div>
                    </div>
                </div>
                <div v-else class="bg-white rounded-2xl border border-slate-200 p-6 text-center text-xs text-slate-500">
                    Tidak ada agenda pada {{ selectedCalendarDate ? `tanggal ${isoToIdDate(selectedCalendarDate)}` : `bulan ${activeMonthLabel}` }}.
                </div>
            </div>
        </div>

        <!-- VIEW 2: AGENDA LIST -->
        <div v-else-if="filteredAgendas.length > 0" class="space-y-3.5">
            <div
                v-for="item in filteredAgendas"
                :key="item.id"
                class="bg-white rounded-2xl border-[1.5px] border-slate-300/85 hover:border-emerald-500/80 transition-all p-5 shadow-xs group flex flex-col md:flex-row md:items-start gap-4"
            >
                <!-- Date Box -->
                <div class="flex flex-col items-center justify-center w-16 h-16 rounded-2xl bg-gradient-to-br from-emerald-50 to-amber-50/70 border border-emerald-200 text-center shrink-0 shadow-2xs group-hover:scale-105 transition-transform">
                    <span class="text-[10px] font-bold text-amber-600 uppercase tracking-wider">{{ item.month }}</span>
                    <span class="text-2xl font-black text-slate-900 leading-none">{{ item.day }}</span>
                    <span class="text-[9px] text-slate-400 font-semibold">{{ item.year }}</span>
                </div>

                <!-- Content -->
                <div class="space-y-2 flex-1 min-w-0">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-2 flex-wrap min-w-0">
                            <span :class="['px-2.5 py-0.5 rounded-lg text-xs font-bold border', item.badgeClass]">
                                {{ item.category }}
                            </span>
                            <h3 class="text-base font-bold text-slate-900 group-hover:text-emerald-950 transition-colors">
                                {{ item.title }}
                            </h3>
                        </div>

                        <!-- Edit & Delete Actions -->
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button
                                type="button"
                                @click="openEditAgendaModal(item)"
                                class="w-8 h-8 rounded-xl border border-slate-200 hover:border-emerald-300 hover:bg-emerald-50 text-slate-500 hover:text-emerald-800 inline-flex items-center justify-center cursor-pointer transition-colors"
                                title="Edit Agenda"
                            >
                                <span class="material-symbols-outlined text-[16px]">edit</span>
                            </button>
                            <button
                                type="button"
                                @click="confirmDeleteAgenda(item)"
                                class="w-8 h-8 rounded-xl border border-slate-200 hover:border-rose-300 hover:bg-rose-50 text-slate-500 hover:text-rose-700 inline-flex items-center justify-center cursor-pointer transition-colors"
                                title="Hapus Agenda"
                            >
                                <span class="material-symbols-outlined text-[16px]">delete</span>
                            </button>
                        </div>
                    </div>

                    <!-- Meta: Date Range (if any), Time, Location, Organizer -->
                    <div class="flex items-center gap-y-1 gap-x-4 text-xs text-slate-500 flex-wrap">
                        <span v-if="formatDateRangeLabel(item)" class="inline-flex items-center gap-1 font-semibold text-emerald-800">
                            <span class="material-symbols-outlined text-[16px] text-emerald-700">date_range</span>
                            {{ formatDateRangeLabel(item) }}
                        </span>
                        <span class="inline-flex items-center gap-1 font-medium text-slate-700">
                            <span class="material-symbols-outlined text-[16px] text-emerald-700">schedule</span>
                            {{ item.time }}
                        </span>
                        <span class="inline-flex items-center gap-1 font-medium text-slate-700">
                            <span class="material-symbols-outlined text-[16px] text-emerald-700">location_on</span>
                            {{ item.location }}
                        </span>
                        <span v-if="item.organizer" class="text-slate-400">
                            Penyelenggara: <strong class="text-slate-600">{{ item.organizer }}</strong>
                        </span>
                    </div>

                    <!-- Description -->
                    <p class="text-xs text-slate-600 leading-relaxed max-w-3xl">
                        {{ item.description }}
                    </p>

                    <!-- Attendees tag -->
                    <div v-if="item.attendees" class="pt-1 flex items-center gap-1.5 text-[11px] text-slate-400">
                        <span class="material-symbols-outlined text-[14px]">group</span>
                        <span>Peserta: {{ item.attendees }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty State -->
        <div v-else class="bg-white rounded-3xl border border-slate-200 p-12 text-center shadow-2xs space-y-3">
            <div class="w-16 h-16 rounded-3xl bg-emerald-50 text-emerald-700 flex items-center justify-center mx-auto border border-emerald-100">
                <span class="material-symbols-outlined text-3xl">event_busy</span>
            </div>
            <h3 class="text-base font-bold text-slate-800">Tidak Ada Agenda Ditemukan</h3>
            <p class="text-xs sm:text-sm text-slate-500 max-w-md mx-auto">
                Tidak ada agenda yang sesuai dengan kriteria filter atau pencarian Anda.
            </p>
        </div>

        <!-- Modal Tambah Agenda -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div
                v-if="showAddModal"
                class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-900/60 backdrop-blur-xs"
                @click.self="showAddModal = false"
            >
                <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden shadow-2xl border border-slate-200">
                    <!-- Modal Header -->
                    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-emerald-700 text-xl">event_upcoming</span>
                            <div>
                                <h3 class="text-sm font-extrabold text-slate-900">
                                    {{ editingAgendaId !== null ? 'Edit Agenda' : 'Tambah Agenda Baru' }}
                                </h3>
                                <p class="text-[11px] text-slate-500">
                                    {{ editingAgendaId !== null ? 'Perbarui detail jadwal agenda terpilih.' : 'Bisa menambahkan lebih dari 1 agenda sekaligus sebelum disimpan.' }}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="showAddModal = false"
                            class="text-slate-400 hover:text-slate-600 rounded-full p-1 cursor-pointer"
                        >
                            <span class="material-symbols-outlined text-[20px]">close</span>
                        </button>
                    </div>

                    <!-- Scrollable Multi-Row Body -->
                    <div class="flex-1 overflow-y-auto px-5 py-4 space-y-3.5">
                        <div
                            v-if="modalError"
                            class="px-3.5 py-2 rounded-xl bg-rose-50 border border-rose-200 text-xs font-bold text-rose-700"
                        >
                            {{ modalError }}
                        </div>

                        <div
                            v-for="(row, idx) in newAgendaRows"
                            :key="row._key"
                            class="rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-2.5"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-900 text-[11px] font-extrabold">
                                    Agenda #{{ idx + 1 }}
                                </span>
                                <button
                                    v-if="newAgendaRows.length > 1"
                                    type="button"
                                    @click="removeAgendaDraftRow(row._key)"
                                    class="inline-flex items-center gap-1 text-[11px] font-bold text-rose-600 hover:text-rose-800 cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[15px]">delete</span>
                                    <span>Hapus</span>
                                </button>
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Judul Agenda <span class="text-rose-500">*</span></label>
                                <input
                                    v-model="row.title"
                                    type="text"
                                    placeholder="Contoh: Rapat Kerja Dewan Guru..."
                                    class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                />
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Kategori</label>
                                    <select
                                        v-model="row.category"
                                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                    >
                                        <option v-for="cat in categories" :key="cat" :value="cat">{{ cat }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Tanggal Mulai <span class="text-rose-500">*</span></label>
                                    <div class="relative flex items-center">
                                        <input
                                            :value="row.date_display"
                                            @input="onDateTextInput(row, 'date', $event.target.value)"
                                            type="text"
                                            maxlength="10"
                                            inputmode="numeric"
                                            placeholder="DD/MM/YYYY"
                                            class="w-full pl-3 pr-9 py-2 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                        />
                                        <button
                                            type="button"
                                            @click="triggerDatePicker($event)"
                                            class="absolute right-2.5 text-slate-400 hover:text-emerald-700 flex items-center cursor-pointer"
                                            title="Pilih Tanggal Mulai"
                                        >
                                            <span class="material-symbols-outlined text-[17px]">calendar_today</span>
                                        </button>
                                        <input
                                            :value="row.date"
                                            @change="onNativeDatePicked(row, 'date', $event.target.value)"
                                            type="date"
                                            class="sr-only"
                                            tabindex="-1"
                                        />
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Tanggal Selesai <span class="text-slate-400 font-normal">(opsional)</span></label>
                                    <div class="relative flex items-center">
                                        <input
                                            :value="row.end_date_display"
                                            @input="onDateTextInput(row, 'end_date', $event.target.value)"
                                            type="text"
                                            maxlength="10"
                                            inputmode="numeric"
                                            placeholder="DD/MM/YYYY"
                                            class="w-full pl-3 pr-9 py-2 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                        />
                                        <button
                                            type="button"
                                            @click="triggerDatePicker($event)"
                                            class="absolute right-2.5 text-slate-400 hover:text-emerald-700 flex items-center cursor-pointer"
                                            title="Pilih Tanggal Selesai"
                                        >
                                            <span class="material-symbols-outlined text-[17px]">calendar_today</span>
                                        </button>
                                        <input
                                            :value="row.end_date"
                                            :min="row.date"
                                            @change="onNativeDatePicked(row, 'end_date', $event.target.value)"
                                            type="date"
                                            class="sr-only"
                                            tabindex="-1"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="block text-[11px] font-semibold text-slate-700">Waktu Kegiatan (Format 24 Jam WIB)</label>
                                    <label class="inline-flex items-center gap-1.5 text-[11px] font-bold text-emerald-800 cursor-pointer select-none">
                                        <input
                                            v-model="row.is_full_day"
                                            type="checkbox"
                                            class="w-3.5 h-3.5 accent-emerald-700 rounded cursor-pointer"
                                        />
                                        <span>1 Hari Penuh</span>
                                    </label>
                                </div>
                                <div v-if="!row.is_full_day" class="grid grid-cols-2 gap-2.5">
                                    <div class="relative flex items-center">
                                        <input
                                            v-model="row.time_start"
                                            @blur="normalizeWibTime(row, 'time_start')"
                                            type="text"
                                            maxlength="5"
                                            list="agenda-wib-times"
                                            aria-label="Jam Mulai (WIB)"
                                            placeholder="07:00"
                                            class="w-full pl-3 pr-11 py-2 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                        />
                                        <span class="absolute right-3 text-[10.5px] font-bold text-emerald-800 pointer-events-none">WIB</span>
                                    </div>
                                    <div class="relative flex items-center">
                                        <input
                                            v-model="row.time_end"
                                            @blur="normalizeWibTime(row, 'time_end')"
                                            type="text"
                                            maxlength="5"
                                            list="agenda-wib-times"
                                            aria-label="Jam Selesai (WIB)"
                                            placeholder="12:00"
                                            class="w-full pl-3 pr-11 py-2 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                        />
                                        <span class="absolute right-3 text-[10.5px] font-bold text-emerald-800 pointer-events-none">WIB</span>
                                    </div>
                                </div>
                                <div v-else class="px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-[11px] font-bold text-emerald-900">
                                    Berlangsung 1 Hari Penuh
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Penyelenggara (Unit)</label>
                                    <select
                                        v-if="organizerOptions.length > 0"
                                        v-model="row.organizer"
                                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                    >
                                        <option
                                            v-if="row.organizer && !organizerOptions.includes(row.organizer)"
                                            :value="row.organizer"
                                        >
                                            {{ row.organizer }}
                                        </option>
                                        <option v-for="org in organizerOptions" :key="org" :value="org">
                                            {{ org }}
                                        </option>
                                    </select>
                                    <input
                                        v-else
                                        v-model="row.organizer"
                                        type="text"
                                        placeholder="Contoh: Yayasan Li Ulil Albab / SMPIT"
                                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Lokasi</label>
                                    <input
                                        v-model="row.location"
                                        type="text"
                                        placeholder="Contoh: Ruang Rapat Utama"
                                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                    />
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Keterangan / Deskripsi</label>
                                <textarea
                                    v-model="row.description"
                                    rows="2"
                                    placeholder="Detail kegiatan, agenda pembahasan, dsb..."
                                    class="w-full p-2.5 bg-white border border-slate-200 rounded-xl text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 resize-none"
                                ></textarea>
                            </div>
                        </div>

                        <button
                            v-if="editingAgendaId === null"
                            type="button"
                            @click="addAgendaDraftRow"
                            class="w-full py-2.5 rounded-xl border-2 border-dashed border-emerald-300 hover:border-emerald-500 bg-emerald-50/40 hover:bg-emerald-50 text-emerald-900 text-xs font-bold inline-flex items-center justify-center gap-1.5 cursor-pointer transition-colors"
                        >
                            <span class="material-symbols-outlined text-[18px]">add_circle</span>
                            <span>Tambah Baris Agenda Lagi</span>
                        </button>
                    </div>

                    <!-- Modal Footer -->
                    <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/70 flex items-center justify-between gap-2.5 shrink-0">
                        <span class="text-[11px] font-bold text-slate-500">
                            {{ editingAgendaId !== null ? 'Mode Sunting' : `Total: ${newAgendaRows.length} agenda` }}
                        </span>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="showAddModal = false"
                                class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-200/70 transition-colors cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                :disabled="isSaving"
                                @click="handleSaveAgenda"
                                class="px-4 py-2 rounded-xl text-xs font-bold text-yellow-200 bg-emerald-900 hover:bg-emerald-800 disabled:opacity-60 transition-colors shadow-2xs cursor-pointer"
                            >
                                <template v-if="isSaving">Menyimpan...</template>
                                <template v-else>
                                    {{ editingAgendaId !== null ? 'Simpan Perubahan' : (newAgendaRows.length > 1 ? `Simpan ${newAgendaRows.length} Agenda` : 'Simpan Agenda') }}
                                </template>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- Modal Konfirmasi Hapus Agenda -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div
                v-if="deletingAgenda"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs"
                @click.self="deletingAgenda = null"
            >
                <div class="bg-white rounded-3xl max-w-sm w-full p-5 space-y-4 shadow-2xl border border-slate-200">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-rose-50 border border-rose-200 text-rose-600 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[20px]">delete_forever</span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-extrabold text-slate-900">Hapus Agenda?</h3>
                            <p class="text-xs text-slate-500 mt-1">
                                Agenda <strong class="text-slate-800">{{ deletingAgenda.title }}</strong> akan dihapus dari daftar.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button
                            type="button"
                            @click="deletingAgenda = null"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="executeDeleteAgenda"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 cursor-pointer"
                        >
                            Ya, Hapus
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
        <datalist id="agenda-wib-times">
            <option v-for="t in WIB_TIME_OPTIONS" :key="t" :value="t" />
        </datalist>
    </div>
</template>

