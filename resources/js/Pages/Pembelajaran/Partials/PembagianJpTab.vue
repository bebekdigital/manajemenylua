<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';

const props = defineProps({
    pembagianJpData: {
        type: Object,
        default: () => ({
            tableReady: false,
            units: [],
            academicYears: [],
            activeAcademicYearId: null,
            allClassrooms: [],
            employeesByUnit: {},
            assignments: [],
        }),
    },
    subjectsByUnit: {
        type: Object,
        default: () => ({}),
    },
});

const emit = defineEmits(['notify']);

// ============================================================
// Filter State: Chip Unit, TA, Semester ("Semua"), & Chip Rombel
// ============================================================
const unitList = computed(() => props.pembagianJpData?.units || []);
const academicYears = computed(() => props.pembagianJpData?.academicYears || []);
const allClassrooms = computed(() => props.pembagianJpData?.allClassrooms || []);
const allAssignments = computed(() => props.pembagianJpData?.assignments || []);

const activeYearRecord = computed(() => {
    const activeId = props.pembagianJpData?.activeAcademicYearId;
    if (activeId) {
        const found = academicYears.value.find((y) => Number(y.id) === Number(activeId));
        if (found) return found;
    }
    return academicYears.value[0] || null;
});

const selectedUnit = ref(unitList.value[0]?.name || '');
const selectedYearName = ref(activeYearRecord.value?.name || 'Semua');
const selectedSemester = ref(activeYearRecord.value?.semester || 'Semua');
const selectedClassroomId = ref('all');
const searchEmployee = ref('');
const onlyAssignedFilter = ref(false);
const showBulkSkPanel = ref(false);
const isSaving = ref(false);
const validationBanner = ref('');

const yearNameOptions = computed(() => {
    const set = new Set();
    for (const y of academicYears.value) {
        if (y.name) set.add(y.name);
    }
    return ['Semua', ...Array.from(set)];
});

const semesterOptions = ['Semua', 'Ganjil', 'Genap'];

// Matching AcademicYear records for current TA + Semester filter
const matchingAcademicYears = computed(() => {
    return academicYears.value.filter((y) => {
        if (selectedYearName.value !== 'Semua' && y.name !== selectedYearName.value) {
            return false;
        }
        if (selectedSemester.value !== 'Semua' && y.semester !== selectedSemester.value) {
            return false;
        }
        return true;
    });
});

const matchingAcademicYearIds = computed(() => new Set(matchingAcademicYears.value.map((y) => Number(y.id))));

// Specific single AcademicYear (when both TA & Semester are NOT "Semua")
const activeSpecificYear = computed(() => {
    if (selectedYearName.value === 'Semua' || selectedSemester.value === 'Semua') {
        return null;
    }
    return matchingAcademicYears.value[0] || null;
});

const periodBounds = computed(() => {
    if (activeSpecificYear.value) {
        return {
            start: activeSpecificYear.value.start_date,
            end: activeSpecificYear.value.end_date,
        };
    }
    if (matchingAcademicYears.value.length > 0) {
        const starts = matchingAcademicYears.value.map((y) => y.start_date).filter(Boolean).sort();
        const ends = matchingAcademicYears.value.map((y) => y.end_date).filter(Boolean).sort();
        return {
            start: starts[0] || '',
            end: ends[ends.length - 1] || '',
        };
    }
    return { start: '', end: '' };
});

function formatIndoDate(dateStr) {
    if (!dateStr) return '-';
    const parts = String(dateStr).slice(0, 10).split('-');
    if (parts.length !== 3) return dateStr;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const m = months[parseInt(parts[1], 10) - 1] || parts[1];
    return `${parseInt(parts[2], 10)} ${m} ${parts[0]}`;
}

// Classrooms matching selectedUnit + TA-Semester filter
const classroomsForFilter = computed(() => {
    return allClassrooms.value.filter((c) => {
        if (c.unit !== selectedUnit.value) return false;
        if (matchingAcademicYears.value.length === 0) return false;
        return matchingAcademicYearIds.value.has(Number(c.academic_year_id));
    });
});

// Keep selectedClassroomId synchronized when Unit / TA / Semester changes
watch(
    [selectedUnit, selectedYearName, selectedSemester, classroomsForFilter],
    () => {
        validationBanner.value = '';
        if (!activeSpecificYear.value) {
            selectedClassroomId.value = 'all';
            return;
        }
        const list = classroomsForFilter.value;
        if (list.length === 0) {
            selectedClassroomId.value = 'all';
            return;
        }
        if (
            selectedClassroomId.value !== 'all' &&
            list.some((c) => Number(c.id) === Number(selectedClassroomId.value))
        ) {
            return;
        }
        if (selectedClassroomId.value !== 'all') {
            selectedClassroomId.value = list[0].id;
        }
    },
    { immediate: true }
);

// Default initial classroom selection to first classroom if specific TA-Semester has classrooms
if (activeSpecificYear.value && classroomsForFilter.value.length > 0) {
    selectedClassroomId.value = classroomsForFilter.value[0].id;
}

const activeClassroom = computed(() => {
    if (!activeSpecificYear.value || selectedClassroomId.value === 'all') return null;
    return classroomsForFilter.value.find((c) => Number(c.id) === Number(selectedClassroomId.value)) || null;
});

const isEditableClassroomMode = computed(() => Boolean(activeSpecificYear.value && activeClassroom.value));

// ============================================================
// Unit Subjects & Employees
// ============================================================
const unitSubjects = computed(() => {
    const list = props.subjectsByUnit?.[selectedUnit.value];
    return Array.isArray(list) ? list : [];
});

const unitSubjectsById = computed(() => {
    const map = new Map();
    for (const s of unitSubjects.value) {
        map.set(Number(s.id), s);
    }
    return map;
});

const unitEmployees = computed(() => {
    const list = props.pembagianJpData?.employeesByUnit?.[selectedUnit.value];
    return Array.isArray(list) ? list : [];
});

// ============================================================
// Draft Rows State for Active Classroom
// ============================================================
const draftRows = ref([]);
const isDirty = ref(false);
let localRowCounter = 1;

const bulkMeta = reactive({
    no_sk: '',
    tanggal_sk: '',
    tmt: '',
    tst: '',
});

watch(
    periodBounds,
    (bounds) => {
        bulkMeta.tmt = bounds.start || '';
        bulkMeta.tst = bounds.end || '';
    },
    { immediate: true }
);

function buildClassroomDraftRows() {
    validationBanner.value = '';
    isDirty.value = false;

    if (!isEditableClassroomMode.value) {
        draftRows.value = [];
        return;
    }

    const ayId = Number(activeSpecificYear.value.id);
    const clsId = Number(activeClassroom.value.id);
    const defaultStart = periodBounds.value.start || '';
    const defaultEnd = periodBounds.value.end || '';

    const savedInClass = allAssignments.value.filter(
        (a) => Number(a.academic_year_id) === ayId && Number(a.classroom_id) === clsId
    );

    const savedByEmp = new Map();
    for (const item of savedInClass) {
        const empId = Number(item.employee_id);
        if (!savedByEmp.has(empId)) savedByEmp.set(empId, []);
        savedByEmp.get(empId).push(item);
    }

    // Merge active unit employees + any historical employee saved in this class
    const employeeCatalog = new Map();
    for (const emp of unitEmployees.value) {
        employeeCatalog.set(Number(emp.id), {
            id: Number(emp.id),
            name: emp.name,
            nipy: emp.nipy || '',
            jabatan: emp.jabatan || '',
        });
    }
    for (const item of savedInClass) {
        const empId = Number(item.employee_id);
        if (!employeeCatalog.has(empId)) {
            employeeCatalog.set(empId, {
                id: empId,
                name: item.employee_name || `Pegawai #${empId}`,
                nipy: item.employee_nipy || '',
                jabatan: 'Riwayat Tersimpan',
            });
        }
    }

    const rows = [];
    for (const emp of employeeCatalog.values()) {
        const empSaved = savedByEmp.get(emp.id) || [];
        if (empSaved.length > 0) {
            empSaved.forEach((saved, idx) => {
                // Match subject_id or fallback by name
                let resolvedSubjectId = saved.subject_id ? Number(saved.subject_id) : '';
                if (!resolvedSubjectId && saved.subject_name) {
                    const byName = unitSubjects.value.find(
                        (s) => s.name.toLowerCase() === String(saved.subject_name).toLowerCase()
                    );
                    if (byName) resolvedSubjectId = Number(byName.id);
                }

                rows.push({
                    _key: `row-${saved.id || localRowCounter++}`,
                    id: saved.id || null,
                    employee_id: emp.id,
                    employee_name: emp.name,
                    employee_nipy: emp.nipy,
                    employee_jabatan: emp.jabatan,
                    is_primary_row: idx === 0,
                    subject_id: resolvedSubjectId,
                    subject_name_fallback: saved.subject_name || '',
                    jp: saved.jp ?? '',
                    no_sk: saved.no_sk || '',
                    tanggal_sk: saved.tanggal_sk || '',
                    tmt: saved.tmt || defaultStart,
                    tst: saved.tst || defaultEnd,
                });
            });
        } else {
            rows.push({
                _key: `draft-${emp.id}-${localRowCounter++}`,
                id: null,
                employee_id: emp.id,
                employee_name: emp.name,
                employee_nipy: emp.nipy,
                employee_jabatan: emp.jabatan,
                is_primary_row: true,
                subject_id: '',
                subject_name_fallback: '',
                jp: '',
                no_sk: '',
                tanggal_sk: '',
                tmt: defaultStart,
                tst: defaultEnd,
            });
        }
    }

    draftRows.value = rows;
}

watch(
    [isEditableClassroomMode, activeSpecificYear, activeClassroom, () => props.pembagianJpData?.assignments, unitEmployees],
    () => {
        buildClassroomDraftRows();
    },
    { immediate: true, deep: true }
);

function markDirty() {
    isDirty.value = true;
    validationBanner.value = '';
}

function countRowsForEmployee(employeeId) {
    return draftRows.value.filter((r) => Number(r.employee_id) === Number(employeeId)).length;
}

function addExtraSubjectRow(sourceRow) {
    const empRowsIndices = [];
    draftRows.value.forEach((r, idx) => {
        if (Number(r.employee_id) === Number(sourceRow.employee_id)) {
            empRowsIndices.push(idx);
        }
    });
    const insertAfterIdx = empRowsIndices.length > 0 ? empRowsIndices[empRowsIndices.length - 1] : draftRows.value.length - 1;

    const newRow = {
        _key: `extra-${sourceRow.employee_id}-${localRowCounter++}`,
        id: null,
        employee_id: sourceRow.employee_id,
        employee_name: sourceRow.employee_name,
        employee_nipy: sourceRow.employee_nipy,
        employee_jabatan: sourceRow.employee_jabatan,
        is_primary_row: false,
        subject_id: '',
        subject_name_fallback: '',
        jp: '',
        no_sk: sourceRow.no_sk || bulkMeta.no_sk || '',
        tanggal_sk: sourceRow.tanggal_sk || bulkMeta.tanggal_sk || '',
        tmt: sourceRow.tmt || bulkMeta.tmt || periodBounds.value.start || '',
        tst: sourceRow.tst || bulkMeta.tst || periodBounds.value.end || '',
    };

    draftRows.value.splice(insertAfterIdx + 1, 0, newRow);
    markDirty();
}

function clearOrRemoveRow(row) {
    const empRowCount = countRowsForEmployee(row.employee_id);
    if (empRowCount > 1) {
        const idx = draftRows.value.findIndex((r) => r._key === row._key);
        if (idx !== -1) {
            draftRows.value.splice(idx, 1);
            // Ensure first remaining row of employee has is_primary_row = true
            const firstRemaining = draftRows.value.find((r) => Number(r.employee_id) === Number(row.employee_id));
            if (firstRemaining) firstRemaining.is_primary_row = true;
            markDirty();
        }
        return;
    }

    row.subject_id = '';
    row.jp = '';
    row.no_sk = '';
    row.tanggal_sk = '';
    row.tmt = periodBounds.value.start || '';
    row.tst = periodBounds.value.end || '';
    markDirty();
}

// ============================================================
// Real-time Quota & Remaining JP Calculation per Subject
// ============================================================
const usedJpBySubjectInDraft = computed(() => {
    const totals = new Map();
    for (const row of draftRows.value) {
        if (!row.subject_id) continue;
        const sid = Number(row.subject_id);
        const jpVal = Math.max(0, Number(row.jp) || 0);
        totals.set(sid, (totals.get(sid) || 0) + jpVal);
    }
    return totals;
});

// Used JP in Recap mode (across filtered classrooms)
const recapAssignments = computed(() => {
    return allAssignments.value.filter((a) => {
        if (a.unit !== selectedUnit.value) return false;
        if (!matchingAcademicYearIds.value.has(Number(a.academic_year_id))) return false;
        if (selectedClassroomId.value !== 'all' && Number(a.classroom_id) !== Number(selectedClassroomId.value)) {
            return false;
        }
        return true;
    });
});

const subjectQuotaList = computed(() => {
    const multiplier = isEditableClassroomMode.value
        ? 1
        : Math.max(1, classroomsForFilter.value.length);

    const recapMap = new Map();
    if (!isEditableClassroomMode.value) {
        for (const a of recapAssignments.value) {
            const key = a.subject_id ? Number(a.subject_id) : a.subject_name;
            recapMap.set(key, (recapMap.get(key) || 0) + (Number(a.jp) || 0));
        }
    }

    return unitSubjects.value.map((sub) => {
        const sid = Number(sub.id);
        const quota = (Number(sub.jp_per_week) || 0) * multiplier;
        const used = isEditableClassroomMode.value
            ? (usedJpBySubjectInDraft.value.get(sid) || 0)
            : (recapMap.get(sid) ?? recapMap.get(sub.name) ?? 0);
        const remaining = quota - used;
        let status = 'empty';
        if (used > quota) status = 'over';
        else if (used === quota && quota > 0) status = 'full';
        else if (used > 0) status = 'partial';

        return {
            id: sid,
            name: sub.name,
            category: sub.category,
            base_jp: Number(sub.jp_per_week) || 0,
            quota,
            used,
            remaining,
            status,
        };
    });
});

const quotaOverview = computed(() => {
    const list = subjectQuotaList.value;
    const totalQuota = list.reduce((s, i) => s + i.quota, 0);
    const totalUsed = list.reduce((s, i) => s + i.used, 0);
    const fullCount = list.filter((i) => i.status === 'full').length;
    const overCount = list.filter((i) => i.status === 'over').length;
    const remainingTotal = Math.max(0, totalQuota - totalUsed);

    return {
        totalQuota,
        totalUsed,
        remainingTotal,
        fullCount,
        overCount,
        subjectCount: list.length,
    };
});

function getSubjectRemainingExcludingRow(subjectId, currentRow) {
    const sub = unitSubjectsById.value.get(Number(subjectId));
    if (!sub) return 0;
    const quota = Number(sub.jp_per_week) || 0;
    let usedOthers = 0;
    for (const r of draftRows.value) {
        if (r._key === currentRow._key) continue;
        if (Number(r.subject_id) === Number(subjectId)) {
            usedOthers += Math.max(0, Number(r.jp) || 0);
        }
    }
    return quota - usedOthers;
}

function getSubjectOptionLabel(sub, currentRow) {
    const rem = getSubjectRemainingExcludingRow(sub.id, currentRow);
    const quota = Number(sub.jp_per_week) || 0;
    if (rem <= 0) {
        return `${sub.name} — Penuh (${quota}/${quota} JP)`;
    }
    if (rem === quota) {
        return `${sub.name} (${quota} JP)`;
    }
    return `${sub.name} — Sisa ${rem} dari ${quota} JP`;
}

function isSubjectOptionDisabled(sub, currentRow) {
    if (Number(currentRow.subject_id) === Number(sub.id)) return false;
    // Prevent selecting same subject twice on same employee
    const sameEmpHasSub = draftRows.value.some(
        (r) =>
            r._key !== currentRow._key &&
            Number(r.employee_id) === Number(currentRow.employee_id) &&
            Number(r.subject_id) === Number(sub.id)
    );
    if (sameEmpHasSub) return true;

    return getSubjectRemainingExcludingRow(sub.id, currentRow) <= 0;
}

function onRowSubjectChange(row) {
    markDirty();
    if (!row.subject_id) {
        row.jp = '';
        return;
    }
    const rem = getSubjectRemainingExcludingRow(row.subject_id, row);
    if (rem > 0) {
        const currentJp = Number(row.jp) || 0;
        if (currentJp <= 0 || currentJp > rem) {
            row.jp = rem;
        }
    }
    if (!row.tmt && periodBounds.value.start) row.tmt = periodBounds.value.start;
    if (!row.tst && periodBounds.value.end) row.tst = periodBounds.value.end;
}

// Teacher cumulative JP across ALL classrooms in current TA-Semester
const teacherSemesterTotalJp = computed(() => {
    const map = new Map();
    if (!activeSpecificYear.value) return map;
    const ayId = Number(activeSpecificYear.value.id);
    const activeClsId = activeClassroom.value ? Number(activeClassroom.value.id) : null;

    for (const a of allAssignments.value) {
        if (Number(a.academic_year_id) !== ayId) continue;
        if (activeClsId && Number(a.classroom_id) === activeClsId) continue;
        const empId = Number(a.employee_id);
        map.set(empId, (map.get(empId) || 0) + (Number(a.jp) || 0));
    }

    for (const r of draftRows.value) {
        if (!r.subject_id) continue;
        const empId = Number(r.employee_id);
        map.set(empId, (map.get(empId) || 0) + (Number(r.jp) || 0));
    }

    return map;
});

function isRowDateOutOfRange(dateVal) {
    if (!dateVal || !periodBounds.value.start || !periodBounds.value.end) return false;
    return dateVal < periodBounds.value.start || dateVal > periodBounds.value.end;
}

function getRowValidationError(row) {
    if (!row.subject_id) return '';
    const sub = unitSubjectsById.value.get(Number(row.subject_id));
    if (!sub) return 'Mapel tidak valid';
    const jp = Number(row.jp) || 0;
    if (jp < 1) return 'JP minimal 1';
    const rem = getSubjectRemainingExcludingRow(row.subject_id, row);
    if (jp > rem) return `Melebihi sisa JP mapel (maks ${Math.max(0, rem)} JP)`;
    if (!row.tmt || !row.tst) return 'TMT & TST wajib diisi';
    if (isRowDateOutOfRange(row.tmt)) return 'TMT di luar rentang TA-Semester';
    if (isRowDateOutOfRange(row.tst)) return 'TST di luar rentang TA-Semester';
    if (row.tst < row.tmt) return 'TST mendahului TMT';
    return '';
}

const visibleDraftRows = computed(() => {
    const q = searchEmployee.value.trim().toLowerCase();
    return draftRows.value.filter((row) => {
        if (onlyAssignedFilter.value && !row.subject_id) {
            return false;
        }
        if (!q) return true;
        const subjectObj = row.subject_id ? unitSubjectsById.value.get(Number(row.subject_id)) : null;
        return (
            String(row.employee_name || '').toLowerCase().includes(q) ||
            String(row.employee_nipy || '').toLowerCase().includes(q) ||
            String(row.no_sk || '').toLowerCase().includes(q) ||
            String(subjectObj?.name || '').toLowerCase().includes(q)
        );
    });
});

// ============================================================
// Bulk SK / Date Helper & Save Submission
// ============================================================
function applyBulkSkMeta(targetMode = 'assigned') {
    if (bulkMeta.tmt && isRowDateOutOfRange(bulkMeta.tmt)) {
        validationBanner.value = `TMT serentak harus berada di antara ${formatIndoDate(periodBounds.value.start)} s.d. ${formatIndoDate(periodBounds.value.end)}.`;
        return;
    }
    if (bulkMeta.tst && isRowDateOutOfRange(bulkMeta.tst)) {
        validationBanner.value = `TST serentak harus berada di antara ${formatIndoDate(periodBounds.value.start)} s.d. ${formatIndoDate(periodBounds.value.end)}.`;
        return;
    }
    if (bulkMeta.tmt && bulkMeta.tst && bulkMeta.tst < bulkMeta.tmt) {
        validationBanner.value = 'TST serentak tidak boleh mendahului TMT.';
        return;
    }

    let applied = 0;
    for (const row of draftRows.value) {
        if (targetMode === 'assigned' && !row.subject_id) continue;
        if (bulkMeta.no_sk.trim() !== '') row.no_sk = bulkMeta.no_sk.trim();
        if (bulkMeta.tanggal_sk) row.tanggal_sk = bulkMeta.tanggal_sk;
        if (bulkMeta.tmt) row.tmt = bulkMeta.tmt;
        if (bulkMeta.tst) row.tst = bulkMeta.tst;
        applied++;
    }

    if (applied > 0) {
        markDirty();
        emit('notify', 'success', `SK & rentang TMT/TST diterapkan ke ${applied} baris.`);
    } else {
        emit('notify', 'error', 'Pilih minimal satu Mapel terlebih dahulu atau gunakan tombol "Semua Baris".');
    }
}

function saveClassroomAssignments() {
    if (!isEditableClassroomMode.value || isSaving.value) return;

    validationBanner.value = '';
    const filledRows = draftRows.value.filter((r) => Boolean(r.subject_id));

    for (const row of filledRows) {
        const err = getRowValidationError(row);
        if (err) {
            validationBanner.value = `${row.employee_name}: ${err}.`;
            emit('notify', 'error', validationBanner.value);
            return;
        }
    }

    isSaving.value = true;
    router.post(
        '/pembelajaran/pembagian-jp/save',
        {
            academic_year_id: activeSpecificYear.value.id,
            unit: selectedUnit.value,
            classroom_id: activeClassroom.value.id,
            rows: filledRows.map((r) => ({
                id: r.id || null,
                employee_id: Number(r.employee_id),
                subject_id: Number(r.subject_id),
                jp: Number(r.jp),
                no_sk: r.no_sk ? String(r.no_sk).trim() : null,
                tanggal_sk: r.tanggal_sk || null,
                tmt: r.tmt,
                tst: r.tst,
            })),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                isDirty.value = false;
            },
            onError: (errors) => {
                const firstKey = Object.keys(errors || {})[0];
                if (firstKey) {
                    validationBanner.value = errors[firstKey];
                    emit('notify', 'error', errors[firstKey]);
                }
            },
            onFinish: () => {
                isSaving.value = false;
            },
        }
    );
}

function jumpToSpecificClassroom(classroom) {
    const ay = academicYears.value.find((y) => Number(y.id) === Number(classroom.academic_year_id));
    if (ay) {
        selectedYearName.value = ay.name;
        selectedSemester.value = ay.semester;
    }
    selectedUnit.value = classroom.unit;
    selectedClassroomId.value = classroom.id;
}

function classroomAssignedJpCount(classroomId) {
    return allAssignments.value
        .filter((a) => Number(a.classroom_id) === Number(classroomId))
        .reduce((sum, a) => sum + (Number(a.jp) || 0), 0);
}

const filteredRecapAssignments = computed(() => {
    const q = searchEmployee.value.trim().toLowerCase();
    if (!q) return recapAssignments.value;
    return recapAssignments.value.filter(
        (a) =>
            String(a.employee_name || '').toLowerCase().includes(q) ||
            String(a.subject_name || '').toLowerCase().includes(q) ||
            String(a.classroom_name || '').toLowerCase().includes(q) ||
            String(a.no_sk || '').toLowerCase().includes(q)
    );
});
</script>

<template>
    <div class="space-y-4">
        <!-- Warning jika tabel belum dimigrasi -->
        <div
            v-if="!pembagianJpData?.tableReady"
            class="p-5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 text-sm"
        >
            <p class="font-bold">Tabel Pembagian JP (`teaching_assignments`) belum tersedia di database.</p>
            <p class="text-xs mt-1 text-amber-800">Jalankan migrasi terlebih dahulu untuk mengaktifkan fitur Pembagian JP.</p>
        </div>

        <template v-else>
            <!-- ============================================================ -->
            <!-- FILTER PANEL: CHIP UNIT, TA, SEMESTER ("SEMUA"), & ROMBEL    -->
            <!-- ============================================================ -->
            <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs space-y-3.5">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <!-- Filter Chip Unit -->
                    <div class="space-y-1.5 min-w-0">
                        <span class="block text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500">
                            Unit Pendidikan
                        </span>
                        <div class="overflow-x-auto no-scrollbar max-w-full">
                            <div class="bg-slate-100 p-1 rounded-full inline-flex items-center gap-0.5 border border-slate-200/90">
                                <button
                                    v-for="u in unitList"
                                    :key="u.name"
                                    type="button"
                                    @click="selectedUnit = u.name"
                                    :class="[
                                        'inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs font-bold transition-all cursor-pointer shrink-0 whitespace-nowrap',
                                        selectedUnit === u.name
                                            ? 'bg-emerald-900 text-yellow-200 shadow-2xs'
                                            : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    <span>{{ u.name }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Filter TA & Semester (Ada Pilihan Semua) -->
                    <div class="flex flex-wrap items-end gap-2.5 shrink-0">
                        <div>
                            <label class="block text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">
                                Tahun Ajaran
                            </label>
                            <select
                                v-model="selectedYearName"
                                class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600 cursor-pointer"
                            >
                                <option v-for="yn in yearNameOptions" :key="yn" :value="yn">
                                    {{ yn === 'Semua' ? 'Semua Tahun Ajaran' : `TA ${yn}` }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">
                                Semester
                            </label>
                            <div class="bg-slate-100 p-1 rounded-xl inline-flex items-center gap-0.5 border border-slate-200">
                                <button
                                    v-for="sem in semesterOptions"
                                    :key="sem"
                                    type="button"
                                    @click="selectedSemester = sem"
                                    :class="[
                                        'px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer',
                                        selectedSemester === sem
                                            ? 'bg-emerald-100 text-emerald-950 border border-emerald-300 shadow-2xs'
                                            : 'text-slate-600 hover:text-slate-900 border border-transparent',
                                    ]"
                                >
                                    {{ sem }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filter Chip Rombel / Kelas + Info Rentang Tanggal -->
                <div class="pt-2.5 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mr-1">
                            Rombel / Kelas:
                        </span>

                        <template v-if="activeSpecificYear && classroomsForFilter.length > 0">
                            <button
                                v-for="cls in classroomsForFilter"
                                :key="cls.id"
                                type="button"
                                @click="selectedClassroomId = cls.id"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold border transition-all cursor-pointer',
                                    Number(selectedClassroomId) === Number(cls.id)
                                        ? 'bg-emerald-100 border-emerald-400 text-emerald-950 shadow-2xs'
                                        : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50',
                                ]"
                            >
                                <span>Kelas {{ cls.name }}</span>
                                <span
                                    :class="[
                                        'px-1.5 py-0.5 rounded-full text-[10px] leading-none font-extrabold',
                                        Number(selectedClassroomId) === Number(cls.id)
                                            ? 'bg-emerald-900 text-yellow-200'
                                            : 'bg-slate-100 text-slate-600',
                                    ]"
                                >
                                    {{ classroomAssignedJpCount(cls.id) }} JP
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="selectedClassroomId = 'all'"
                                :class="[
                                    'inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold border transition-all cursor-pointer',
                                    selectedClassroomId === 'all'
                                        ? 'bg-slate-800 border-slate-900 text-white'
                                        : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100',
                                ]"
                            >
                                <span class="material-symbols-outlined text-[14px]">summarize</span>
                                <span>Semua Kelas (Rekap)</span>
                            </button>
                        </template>

                        <span v-else-if="!activeSpecificYear" class="text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-3 py-1 rounded-full">
                            Mode Rekap Lintas Periode — Pilih TA &amp; Semester spesifik untuk mengedit per kelas
                        </span>

                        <span v-else class="text-xs text-slate-500">
                            Belum ada kelas terdaftar pada {{ selectedUnit }} ({{ selectedYearName }} {{ selectedSemester }}).
                            <Link href="/pembelajaran/kelas" class="font-bold text-emerald-800 underline ml-1">Tambah Kelas</Link>
                        </span>
                    </div>

                    <div
                        v-if="periodBounds.start && periodBounds.end"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[11px] font-bold text-emerald-950 shrink-0 self-start sm:self-auto"
                    >
                        <span class="material-symbols-outlined text-[15px] text-emerald-700">date_range</span>
                        <span>Rentang TMT–TST: {{ formatIndoDate(periodBounds.start) }} – {{ formatIndoDate(periodBounds.end) }}</span>
                    </div>
                </div>
            </div>

            <!-- Empty State jika Unit belum memiliki Mapel di Atur Mapel -->
            <div
                v-if="unitSubjects.length === 0"
                class="rounded-2xl border border-dashed border-amber-300 bg-amber-50/60 p-7 text-center space-y-2.5"
            >
                <span class="material-symbols-outlined text-[36px] text-amber-600">library_books</span>
                <p class="text-sm font-extrabold text-slate-900">
                    Daftar Mata Pelajaran &amp; JP untuk unit "{{ selectedUnit }}" belum diatur
                </p>
                <p class="text-xs text-slate-600 max-w-lg mx-auto">
                    Atur terlebih dahulu daftar Nama Mapel dan ketentuan Jumlah JP pada halaman Atur Mapel agar kuota per mapel dapat dihitung otomatis.
                </p>
                <div>
                    <Link
                        :href="`/pembelajaran/mapel?unit=${encodeURIComponent(selectedUnit)}`"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs shadow-xs"
                    >
                        <span class="material-symbols-outlined text-[17px]">library_books</span>
                        <span>Buka Atur Mapel ({{ selectedUnit }})</span>
                    </Link>
                </div>
            </div>

            <template v-else>
                <!-- ============================================================ -->
                <!-- TRACKER KETERISIAN & SISA JP PER MAPEL                       -->
                <!-- ============================================================ -->
                <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-[20px] text-emerald-800">donut_large</span>
                            <div>
                                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900">
                                    Status Kuota &amp; Sisa JP Mata Pelajaran
                                    <template v-if="isEditableClassroomMode">
                                        • Kelas {{ activeClassroom.name }}
                                    </template>
                                    <template v-else>
                                        • Rekap ({{ classroomsForFilter.length }} Rombel)
                                    </template>
                                </h3>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
                            <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-950 border border-emerald-300">
                                Terpakai: {{ quotaOverview.totalUsed }} / {{ quotaOverview.totalQuota }} JP
                            </span>
                            <span
                                :class="[
                                    'px-2.5 py-1 rounded-full border',
                                    quotaOverview.remainingTotal === 0 && quotaOverview.overCount === 0
                                        ? 'bg-emerald-900 text-yellow-200 border-emerald-950'
                                        : 'bg-amber-50 text-amber-900 border-amber-200',
                                ]"
                            >
                                Sisa: {{ quotaOverview.remainingTotal }} JP
                            </span>
                            <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 border border-slate-200">
                                {{ quotaOverview.fullCount }}/{{ quotaOverview.subjectCount }} Mapel Terpenuhi
                            </span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-2">
                        <div
                            v-for="sq in subjectQuotaList"
                            :key="sq.id"
                            :class="[
                                'px-3 py-2 rounded-xl border flex items-center justify-between gap-2 text-xs transition-colors',
                                sq.status === 'full'
                                    ? 'bg-emerald-50/80 border-emerald-300 text-emerald-950'
                                    : sq.status === 'over'
                                      ? 'bg-rose-50 border-rose-300 text-rose-950'
                                      : sq.status === 'partial'
                                        ? 'bg-amber-50/70 border-amber-300 text-amber-950'
                                        : 'bg-slate-50/70 border-slate-200 text-slate-600',
                            ]"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="font-bold truncate" :title="sq.name">{{ sq.name }}</p>
                                <p class="text-[10.5px] font-semibold opacity-85">
                                    <template v-if="sq.status === 'full'">Sudah dipakai semua</template>
                                    <template v-else-if="sq.status === 'over'">Melebihi {{ Math.abs(sq.remaining) }} JP!</template>
                                    <template v-else>Masih sisa {{ sq.remaining }} JP</template>
                                </p>
                            </div>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-lg text-[11px] font-extrabold shrink-0',
                                    sq.status === 'full'
                                        ? 'bg-emerald-800 text-yellow-200'
                                        : sq.status === 'over'
                                          ? 'bg-rose-700 text-white'
                                          : sq.status === 'partial'
                                            ? 'bg-amber-200/80 text-amber-950'
                                            : 'bg-slate-200 text-slate-700',
                                ]"
                            >
                                {{ sq.used }}/{{ sq.quota }} JP
                            </span>
                        </div>
                    </div>
                </div>

                <!-- ============================================================ -->
                <!-- MODE 1: INPUT & EDIT PEMBAGIAN JP PER KELAS SPESIFIK         -->
                <!-- ============================================================ -->
                <template v-if="isEditableClassroomMode">
                    <!-- Action Toolbar: Search, Filter Mengajar, Bulk SK Toggle, & Save -->
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-2.5">
                        <div class="flex flex-wrap items-center gap-2 flex-1">
                            <div class="relative flex-1 min-w-[210px] max-w-sm">
                                <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-[18px] pointer-events-none">search</span>
                                <input
                                    v-model="searchEmployee"
                                    type="text"
                                    placeholder="Cari pegawai, NIPY, mapel, atau SK..."
                                    class="w-full pl-9 pr-3.5 py-2 rounded-full border border-slate-300 bg-white text-xs font-medium text-slate-800 focus:outline-none focus:border-emerald-600"
                                />
                            </div>

                            <button
                                type="button"
                                @click="onlyAssignedFilter = !onlyAssignedFilter"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-3 py-2 rounded-full border text-xs font-bold cursor-pointer transition-colors',
                                    onlyAssignedFilter
                                        ? 'bg-emerald-100 border-emerald-300 text-emerald-950'
                                        : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50',
                                ]"
                            >
                                <span class="material-symbols-outlined text-[16px]">filter_list</span>
                                <span>{{ onlyAssignedFilter ? 'Hanya yang Mengajar' : 'Semua Pegawai Unit' }}</span>
                            </button>

                            <button
                                type="button"
                                @click="showBulkSkPanel = !showBulkSkPanel"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-3 py-2 rounded-full border text-xs font-bold cursor-pointer transition-colors',
                                    showBulkSkPanel
                                        ? 'bg-amber-100 border-amber-300 text-amber-950'
                                        : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50',
                                ]"
                            >
                                <span class="material-symbols-outlined text-[16px]">auto_fix_high</span>
                                <span>Isi SK &amp; TMT/TST Serentak</span>
                            </button>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <button
                                v-if="isDirty"
                                type="button"
                                @click="buildClassroomDraftRows"
                                class="inline-flex items-center gap-1 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-300 text-xs font-bold text-slate-700 cursor-pointer"
                            >
                                <span class="material-symbols-outlined text-[16px]">undo</span>
                                <span>Reset</span>
                            </button>

                            <button
                                type="button"
                                :disabled="isSaving"
                                @click="saveClassroomAssignments"
                                class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-emerald-900 hover:bg-emerald-800 text-yellow-200 font-bold text-xs sm:text-[13px] shadow-xs cursor-pointer active:scale-95 disabled:opacity-60"
                            >
                                <span class="material-symbols-outlined text-[18px]">{{ isSaving ? 'progress_activity' : 'save' }}</span>
                                <span>{{ isSaving ? 'Menyimpan...' : `Simpan Pembagian JP (${activeClassroom.name})` }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Panel Isi Serentak SK, Tgl SK, TMT, TST -->
                    <div
                        v-if="showBulkSkPanel"
                        class="rounded-2xl border border-amber-300 bg-amber-50/70 p-4 space-y-3"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-extrabold text-amber-950 uppercase tracking-wider">
                                Isi Cepat Nomor SK, Tanggal SK, TMT, &amp; TST Kolektif
                            </p>
                            <span class="text-[11px] font-semibold text-amber-900">
                                Rentang wajib: {{ formatIndoDate(periodBounds.start) }} – {{ formatIndoDate(periodBounds.end) }}
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                            <div>
                                <label class="block text-[10.5px] font-bold uppercase text-slate-600 mb-1">Nomor SK</label>
                                <input
                                    v-model="bulkMeta.no_sk"
                                    type="text"
                                    placeholder="Contoh: 012/SK-KBM/YLUA/VII/2026"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                />
                            </div>
                            <div>
                                <label class="block text-[10.5px] font-bold uppercase text-slate-600 mb-1">Tanggal SK</label>
                                <input
                                    v-model="bulkMeta.tanggal_sk"
                                    type="date"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                />
                            </div>
                            <div>
                                <label class="block text-[10.5px] font-bold uppercase text-slate-600 mb-1">TMT</label>
                                <input
                                    v-model="bulkMeta.tmt"
                                    type="date"
                                    :min="periodBounds.start"
                                    :max="periodBounds.end"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                />
                            </div>
                            <div>
                                <label class="block text-[10.5px] font-bold uppercase text-slate-600 mb-1">TST</label>
                                <input
                                    v-model="bulkMeta.tst"
                                    type="date"
                                    :min="bulkMeta.tmt || periodBounds.start"
                                    :max="periodBounds.end"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                />
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-end gap-2">
                            <button
                                type="button"
                                @click="applyBulkSkMeta('all')"
                                class="px-3.5 py-1.5 rounded-xl bg-white hover:bg-slate-50 border border-amber-300 text-xs font-bold text-amber-950 cursor-pointer"
                            >
                                Terapkan ke Semua Baris
                            </button>
                            <button
                                type="button"
                                @click="applyBulkSkMeta('assigned')"
                                class="px-3.5 py-1.5 rounded-xl bg-amber-900 hover:bg-amber-800 text-yellow-100 text-xs font-bold cursor-pointer"
                            >
                                Terapkan ke Baris yang Sudah Pilih Mapel
                            </button>
                        </div>
                    </div>

                    <!-- Validation Error Banner -->
                    <div
                        v-if="validationBanner"
                        class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-bold text-rose-800 flex items-center gap-2"
                    >
                        <span class="material-symbols-outlined text-[18px] text-rose-600">error</span>
                        <span>{{ validationBanner }}</span>
                    </div>

                    <!-- Empty Employee State -->
                    <div
                        v-if="draftRows.length === 0"
                        class="rounded-2xl border border-dashed border-slate-300 bg-slate-50/70 p-8 text-center space-y-2"
                    >
                        <span class="material-symbols-outlined text-[36px] text-slate-300">badge</span>
                        <p class="text-sm font-bold text-slate-700">Belum ada pegawai aktif yang memiliki penugasan di unit "{{ selectedUnit }}".</p>
                        <p class="text-xs text-slate-500">Pastikan pegawai sudah memiliki Riwayat Penugasan aktif pada unit ini di menu Data Pegawai.</p>
                    </div>

                    <template v-else>
                        <!-- Desktop Table -->
                        <div class="hidden lg:block bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-200 text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500">
                                            <th class="py-3 pl-4 pr-2 w-10 text-center">No</th>
                                            <th class="py-3 px-2.5 min-w-[220px]">Pegawai ({{ selectedUnit }})</th>
                                            <th class="py-3 px-2.5 min-w-[230px]">Mata Pelajaran</th>
                                            <th class="py-3 px-2 w-24 text-center">JP</th>
                                            <th class="py-3 px-2.5 min-w-[155px]">No. SK</th>
                                            <th class="py-3 px-2 w-34">Tgl SK</th>
                                            <th class="py-3 px-2 w-34">TMT</th>
                                            <th class="py-3 px-2 w-34">TST</th>
                                            <th class="py-3 pl-2 pr-4 w-20 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 text-xs">
                                        <tr
                                            v-for="(row, idx) in visibleDraftRows"
                                            :key="row._key"
                                            :class="[
                                                'transition-colors align-top',
                                                getRowValidationError(row)
                                                    ? 'bg-rose-50/50'
                                                    : row.subject_id
                                                      ? 'bg-emerald-50/25 hover:bg-emerald-50/45'
                                                      : 'hover:bg-slate-50/70',
                                            ]"
                                        >
                                            <td class="py-3 pl-4 pr-2 text-center font-bold text-slate-400">
                                                {{ idx + 1 }}
                                            </td>

                                            <!-- Pegawai -->
                                            <td class="py-2.5 px-2.5">
                                                <div class="flex items-start justify-between gap-2">
                                                    <div class="min-w-0">
                                                        <p class="font-bold text-slate-900 leading-snug">
                                                            {{ row.employee_name }}
                                                        </p>
                                                        <p class="text-[10.5px] text-slate-500 truncate">
                                                            {{ row.employee_jabatan || 'Pegawai Unit' }}
                                                            <template v-if="row.employee_nipy"> • {{ row.employee_nipy }}</template>
                                                        </p>
                                                        <span
                                                            v-if="(teacherSemesterTotalJp.get(Number(row.employee_id)) || 0) > 0"
                                                            class="inline-block mt-1 px-2 py-0.5 rounded-md bg-emerald-100/80 text-emerald-900 text-[10px] font-extrabold"
                                                        >
                                                            Total Semester Ini: {{ teacherSemesterTotalJp.get(Number(row.employee_id)) }} JP
                                                        </span>
                                                    </div>

                                                    <button
                                                        v-if="row.is_primary_row"
                                                        type="button"
                                                        @click="addExtraSubjectRow(row)"
                                                        class="inline-flex items-center gap-0.5 px-2 py-1 rounded-lg bg-slate-100 hover:bg-emerald-100 text-slate-700 hover:text-emerald-950 text-[10.5px] font-bold shrink-0 cursor-pointer transition-colors"
                                                        title="Tambah mata pelajaran lain untuk pegawai ini di kelas ini"
                                                    >
                                                        <span class="material-symbols-outlined text-[13px]">add</span>
                                                        <span>Mapel</span>
                                                    </button>
                                                </div>
                                            </td>

                                            <!-- Mapel -->
                                            <td class="py-2.5 px-2.5">
                                                <select
                                                    v-model="row.subject_id"
                                                    @change="onRowSubjectChange(row)"
                                                    class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"
                                                >
                                                    <option value="">-- Tidak Mengajar di Kelas Ini --</option>
                                                    <option
                                                        v-for="sub in unitSubjects"
                                                        :key="sub.id"
                                                        :value="sub.id"
                                                        :disabled="isSubjectOptionDisabled(sub, row)"
                                                    >
                                                        {{ getSubjectOptionLabel(sub, row) }}
                                                    </option>
                                                </select>
                                                <p v-if="getRowValidationError(row)" class="text-[10.5px] font-bold text-rose-600 mt-1">
                                                    {{ getRowValidationError(row) }}
                                                </p>
                                            </td>

                                            <!-- JP -->
                                            <td class="py-2.5 px-2 text-center">
                                                <input
                                                    v-model.number="row.jp"
                                                    type="number"
                                                    min="1"
                                                    :max="row.subject_id ? Math.max(1, getSubjectRemainingExcludingRow(row.subject_id, row)) : 40"
                                                    :disabled="!row.subject_id"
                                                    @input="markDirty"
                                                    placeholder="-"
                                                    class="w-16 text-center py-2 rounded-xl border border-slate-300 bg-white text-xs font-extrabold text-emerald-950 focus:outline-none focus:border-emerald-600 disabled:bg-slate-100 disabled:text-slate-400"
                                                />
                                            </td>

                                            <!-- No SK -->
                                            <td class="py-2.5 px-2.5">
                                                <input
                                                    v-model="row.no_sk"
                                                    type="text"
                                                    :disabled="!row.subject_id"
                                                    @input="markDirty"
                                                    placeholder="Nomor SK..."
                                                    class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white text-xs font-medium text-slate-800 focus:outline-none focus:border-emerald-600 disabled:bg-slate-100"
                                                />
                                            </td>

                                            <!-- Tgl SK -->
                                            <td class="py-2.5 px-2">
                                                <input
                                                    v-model="row.tanggal_sk"
                                                    type="date"
                                                    :disabled="!row.subject_id"
                                                    @input="markDirty"
                                                    class="w-full px-2 py-2 rounded-xl border border-slate-300 bg-white text-[11.5px] font-medium text-slate-800 focus:outline-none focus:border-emerald-600 disabled:bg-slate-100"
                                                />
                                            </td>

                                            <!-- TMT -->
                                            <td class="py-2.5 px-2">
                                                <input
                                                    v-model="row.tmt"
                                                    type="date"
                                                    :min="periodBounds.start"
                                                    :max="periodBounds.end"
                                                    :disabled="!row.subject_id"
                                                    @input="markDirty"
                                                    class="w-full px-2 py-2 rounded-xl border bg-white text-[11.5px] font-semibold focus:outline-none disabled:bg-slate-100"
                                                    :class="row.subject_id && isRowDateOutOfRange(row.tmt) ? 'border-rose-400 text-rose-700' : 'border-slate-300 text-slate-800 focus:border-emerald-600'"
                                                />
                                            </td>

                                            <!-- TST -->
                                            <td class="py-2.5 px-2">
                                                <input
                                                    v-model="row.tst"
                                                    type="date"
                                                    :min="row.tmt || periodBounds.start"
                                                    :max="periodBounds.end"
                                                    :disabled="!row.subject_id"
                                                    @input="markDirty"
                                                    class="w-full px-2 py-2 rounded-xl border bg-white text-[11.5px] font-semibold focus:outline-none disabled:bg-slate-100"
                                                    :class="row.subject_id && (isRowDateOutOfRange(row.tst) || (row.tmt && row.tst < row.tmt)) ? 'border-rose-400 text-rose-700' : 'border-slate-300 text-slate-800 focus:border-emerald-600'"
                                                />
                                            </td>

                                            <!-- Aksi -->
                                            <td class="py-2.5 pl-2 pr-4 text-right">
                                                <button
                                                    v-if="row.subject_id || countRowsForEmployee(row.employee_id) > 1"
                                                    type="button"
                                                    @click="clearOrRemoveRow(row)"
                                                    class="w-8 h-8 rounded-lg border border-slate-200 hover:border-rose-300 hover:bg-rose-50 text-slate-500 hover:text-rose-700 inline-flex items-center justify-center cursor-pointer"
                                                    :title="countRowsForEmployee(row.employee_id) > 1 ? 'Hapus baris mapel tambahan' : 'Kosongkan penugasan baris ini'"
                                                >
                                                    <span class="material-symbols-outlined text-[17px]">
                                                        {{ countRowsForEmployee(row.employee_id) > 1 ? 'delete' : 'backspace' }}
                                                    </span>
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Mobile & Tablet Stacked Cards -->
                        <div class="lg:hidden space-y-3">
                            <div
                                v-for="(row, idx) in visibleDraftRows"
                                :key="`m-${row._key}`"
                                class="rounded-2xl border p-4 bg-white shadow-2xs space-y-3"
                                :class="[
                                    getRowValidationError(row)
                                        ? 'border-rose-300 bg-rose-50/30'
                                        : row.subject_id
                                          ? 'border-emerald-300 bg-emerald-50/20'
                                          : 'border-slate-200',
                                ]"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <span class="text-[10px] font-extrabold text-slate-400">#{{ idx + 1 }}</span>
                                        <h4 class="text-sm font-extrabold text-slate-900">{{ row.employee_name }}</h4>
                                        <p class="text-[11px] text-slate-500">{{ row.employee_jabatan || 'Pegawai Unit' }}</p>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <button
                                            v-if="row.is_primary_row"
                                            type="button"
                                            @click="addExtraSubjectRow(row)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-800 text-[11px] font-bold cursor-pointer"
                                        >
                                            <span class="material-symbols-outlined text-[14px]">add</span>
                                            <span>Mapel</span>
                                        </button>
                                        <button
                                            v-if="row.subject_id || countRowsForEmployee(row.employee_id) > 1"
                                            type="button"
                                            @click="clearOrRemoveRow(row)"
                                            class="w-8 h-8 rounded-lg border border-slate-200 text-rose-600 flex items-center justify-center cursor-pointer"
                                        >
                                            <span class="material-symbols-outlined text-[17px]">delete</span>
                                        </button>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                    <div class="sm:col-span-2">
                                        <label class="block text-[10.5px] font-bold uppercase text-slate-500 mb-1">Mata Pelajaran</label>
                                        <select
                                            v-model="row.subject_id"
                                            @change="onRowSubjectChange(row)"
                                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                                        >
                                            <option value="">-- Tidak Mengajar di Kelas Ini --</option>
                                            <option
                                                v-for="sub in unitSubjects"
                                                :key="sub.id"
                                                :value="sub.id"
                                                :disabled="isSubjectOptionDisabled(sub, row)"
                                            >
                                                {{ getSubjectOptionLabel(sub, row) }}
                                            </option>
                                        </select>
                                    </div>

                                    <div>
                                        <label class="block text-[10.5px] font-bold uppercase text-slate-500 mb-1">Jumlah JP</label>
                                        <input
                                            v-model.number="row.jp"
                                            type="number"
                                            min="1"
                                            :disabled="!row.subject_id"
                                            @input="markDirty"
                                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-extrabold text-emerald-950 disabled:bg-slate-100"
                                        />
                                    </div>
                                </div>

                                <div v-if="row.subject_id" class="grid grid-cols-2 gap-2.5 pt-1">
                                    <div>
                                        <label class="block text-[10.5px] font-bold uppercase text-slate-500 mb-1">No. SK</label>
                                        <input
                                            v-model="row.no_sk"
                                            type="text"
                                            @input="markDirty"
                                            placeholder="Nomor SK..."
                                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs"
                                        />
                                    </div>
                                    <div>
                                        <label class="block text-[10.5px] font-bold uppercase text-slate-500 mb-1">Tgl SK</label>
                                        <input
                                            v-model="row.tanggal_sk"
                                            type="date"
                                            @input="markDirty"
                                            class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white text-xs"
                                        />
                                    </div>
                                    <div>
                                        <label class="block text-[10.5px] font-bold uppercase text-slate-500 mb-1">TMT</label>
                                        <input
                                            v-model="row.tmt"
                                            type="date"
                                            :min="periodBounds.start"
                                            :max="periodBounds.end"
                                            @input="markDirty"
                                            class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold"
                                        />
                                    </div>
                                    <div>
                                        <label class="block text-[10.5px] font-bold uppercase text-slate-500 mb-1">TST</label>
                                        <input
                                            v-model="row.tst"
                                            type="date"
                                            :min="row.tmt || periodBounds.start"
                                            :max="periodBounds.end"
                                            @input="markDirty"
                                            class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white text-xs font-semibold"
                                        />
                                    </div>
                                </div>

                                <p v-if="getRowValidationError(row)" class="text-[11px] font-bold text-rose-600">
                                    {{ getRowValidationError(row) }}
                                </p>
                            </div>
                        </div>
                    </template>
                </template>

                <!-- ============================================================ -->
                <!-- MODE 2: REKAPITULASI (SEMUA KELAS / SEMUA TA / SEMUA SEM)    -->
                <!-- ============================================================ -->
                <template v-else>
                    <div class="flex flex-wrap items-center justify-between gap-2.5">
                        <div class="relative flex-1 min-w-[220px] max-w-sm">
                            <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-[18px] pointer-events-none">search</span>
                            <input
                                v-model="searchEmployee"
                                type="text"
                                placeholder="Cari pegawai, mapel, kelas, atau SK..."
                                class="w-full pl-9 pr-3.5 py-2 rounded-full border border-slate-300 bg-white text-xs font-medium text-slate-800 focus:outline-none focus:border-emerald-600"
                            />
                        </div>

                        <div v-if="classroomsForFilter.length > 0" class="flex flex-wrap items-center gap-1.5">
                            <span class="text-xs font-bold text-slate-500">Pilih kelas untuk isi/edit:</span>
                            <button
                                v-for="cls in classroomsForFilter.slice(0, 8)"
                                :key="`jump-${cls.id}`"
                                type="button"
                                @click="jumpToSpecificClassroom(cls)"
                                class="px-3 py-1 rounded-full bg-emerald-900 hover:bg-emerald-800 text-yellow-200 text-xs font-bold cursor-pointer"
                            >
                                {{ cls.name }}
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="filteredRecapAssignments.length === 0"
                        class="rounded-2xl border border-dashed border-slate-300 bg-slate-50/70 p-9 text-center space-y-2"
                    >
                        <span class="material-symbols-outlined text-[38px] text-slate-300">assignment_ind</span>
                        <p class="text-sm font-bold text-slate-700">Belum ada pembagian JP tersimpan pada filter ini.</p>
                        <p class="text-xs text-slate-500">Pilih Tahun Ajaran, Semester, dan Rombel/Kelas spesifik di atas untuk mulai mengisi pembagian JP.</p>
                    </div>

                    <div v-else class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500">
                                        <th class="py-3 pl-4 pr-2 w-10 text-center">No</th>
                                        <th class="py-3 px-3">Periode</th>
                                        <th class="py-3 px-3">Kelas</th>
                                        <th class="py-3 px-3">Pegawai</th>
                                        <th class="py-3 px-3">Mata Pelajaran</th>
                                        <th class="py-3 px-3 text-center">JP</th>
                                        <th class="py-3 px-3">No. SK &amp; Tgl SK</th>
                                        <th class="py-3 pl-3 pr-4">TMT – TST</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-xs">
                                    <tr
                                        v-for="(item, idx) in filteredRecapAssignments"
                                        :key="`recap-${item.id}`"
                                        class="hover:bg-slate-50/80"
                                    >
                                        <td class="py-2.5 pl-4 pr-2 text-center font-bold text-slate-400">{{ idx + 1 }}</td>
                                        <td class="py-2.5 px-3 font-semibold text-slate-700 whitespace-nowrap">
                                            {{ item.academic_year_name }} • {{ item.semester }}
                                        </td>
                                        <td class="py-2.5 px-3">
                                            <button
                                                type="button"
                                                @click="jumpToSpecificClassroom({ id: item.classroom_id, academic_year_id: item.academic_year_id, unit: item.unit })"
                                                class="px-2.5 py-0.5 rounded-full bg-emerald-100 hover:bg-emerald-200 text-emerald-950 font-extrabold text-[11px] cursor-pointer"
                                            >
                                                Kelas {{ item.classroom_name }}
                                            </button>
                                        </td>
                                        <td class="py-2.5 px-3 font-bold text-slate-900">{{ item.employee_name }}</td>
                                        <td class="py-2.5 px-3 font-semibold text-slate-800">{{ item.subject_name }}</td>
                                        <td class="py-2.5 px-3 text-center">
                                            <span class="px-2.5 py-0.5 rounded-lg bg-emerald-900 text-yellow-200 font-extrabold text-[11px]">
                                                {{ item.jp }} JP
                                            </span>
                                        </td>
                                        <td class="py-2.5 px-3 text-slate-600">
                                            <span v-if="item.no_sk" class="font-semibold text-slate-800">{{ item.no_sk }}</span>
                                            <span v-else class="text-slate-400">-</span>
                                            <span v-if="item.tanggal_sk" class="block text-[10.5px] text-slate-500">
                                                {{ formatIndoDate(item.tanggal_sk) }}
                                            </span>
                                        </td>
                                        <td class="py-2.5 pl-3 pr-4 text-[11px] font-semibold text-slate-700 whitespace-nowrap">
                                            {{ formatIndoDate(item.tmt) }} – {{ formatIndoDate(item.tst) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>
            </template>
        </template>
    </div>
</template>
