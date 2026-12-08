import { ref } from 'vue';
import axios from 'axios';

// Module-level singleton state shared between TopNav (desktop) and SidebarNav (mobile bottom bar)
const pendingApprovalsCount = ref(0);
const pendingApprovalsList = ref([]);
const isLoadingApprovals = ref(false);
let approvalsPollInterval = null;
let subscribersCount = 0;
let lastFetchedAt = 0;

const POLL_INTERVAL_MS = 180000;
const MIN_REFETCH_GAP_MS = 30000;

export function usePendingApprovals() {
    async function fetchPendingApprovals(force = false) {
        if (isLoadingApprovals.value) return;
        const now = Date.now();
        if (!force && now - lastFetchedAt < MIN_REFETCH_GAP_MS) {
            return;
        }
        if (typeof document !== 'undefined' && document.visibilityState === 'hidden' && !force) {
            return;
        }

        try {
            isLoadingApprovals.value = true;
            lastFetchedAt = now;
            const response = await axios.get('/staff/permits/pending-approvals');
            if (response.data) {
                pendingApprovalsCount.value = response.data.count ?? 0;
                pendingApprovalsList.value = response.data.items ?? [];
            }
        } catch {
            // Ignore temporary network errors silently
        } finally {
            isLoadingApprovals.value = false;
        }
    }

    function onVisibilityChange() {
        if (typeof document !== 'undefined' && document.visibilityState === 'visible') {
            fetchPendingApprovals(false);
        }
    }

    function startApprovalsPolling() {
        subscribersCount++;
        if (subscribersCount === 1) {
            fetchPendingApprovals(false);
            approvalsPollInterval = setInterval(() => fetchPendingApprovals(false), POLL_INTERVAL_MS);
            if (typeof document !== 'undefined') {
                document.addEventListener('visibilitychange', onVisibilityChange);
            }
        }
    }

    function stopApprovalsPolling() {
        subscribersCount = Math.max(0, subscribersCount - 1);
        if (subscribersCount === 0) {
            if (approvalsPollInterval) {
                clearInterval(approvalsPollInterval);
                approvalsPollInterval = null;
            }
            if (typeof document !== 'undefined') {
                document.removeEventListener('visibilitychange', onVisibilityChange);
            }
        }
    }

    function setCount(val) {
        if (typeof val === 'number') {
            pendingApprovalsCount.value = val;
        }
    }

    return {
        pendingApprovalsCount,
        pendingApprovalsList,
        isLoadingApprovals,
        fetchPendingApprovals,
        startApprovalsPolling,
        stopApprovalsPolling,
        setCount,
    };
}

