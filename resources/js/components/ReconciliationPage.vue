<script setup>
import axios from 'axios';
import { inject, onMounted, ref, watch } from 'vue';
import { computed } from 'vue';
import ModuleDataCharts from './ModuleDataCharts.vue';

const props = defineProps({ businessId: { type: [Number, String], required: true }, currency: { type: String, required: true } });
const businessTimezone = inject('businessTimezone', 'UTC');
const dateFilter = inject('dateFilter', ref('day'));
const queue = ref([]);
const queuePagination = ref({ current_page: 1, last_page: 1, per_page: 25, total: 0 });
const page = ref(1);
const auditLogs = ref([]);
const selectedSales = ref({});
const reasons = ref({});
const loading = ref(false);
const running = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const matchingTransactionId = ref(null);
const queueStatusChart = computed(() => ['unmatched', 'review'].map(status => ({ label: status === 'review' ? 'Needs review' : 'Unmatched', value: queue.value.filter(item => item.status === status).reduce((sum, item) => sum + Number(item.amount || 0), 0) })).filter(item => item.value));
const queueChannelChart = computed(() => [...new Set(queue.value.map(item => item.payment_channel || 'Unassigned channel'))].map(label => ({ label, value: queue.value.filter(item => (item.payment_channel || 'Unassigned channel') === label).reduce((sum, item) => sum + Number(item.amount || 0), 0) })).filter(item => item.value));

const money = amount => new Intl.NumberFormat('en-KE', {
    style: 'currency', currency: props.currency, maximumFractionDigits: 0,
}).format(Number(amount || 0));
const localTime = value => new Intl.DateTimeFormat('en-KE', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: businessTimezone.value,
}).format(new Date(value));
const auditLabel = event => ({
    'transaction.auto_matched': 'Automatically matched',
    'transaction.flagged_for_review': 'Flagged for review',
    'transaction.manually_matched': 'Manually matched',
}[event] || event);

async function loadQueue() {
    loading.value = true;
    errorMessage.value = '';

    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/reconciliation`, { params: { page: page.value, range: dateFilter.value } });
        queue.value = response.data.data.transactions.data;
        queuePagination.value = response.data.data.transactions;
        page.value = response.data.data.transactions.current_page;
        auditLogs.value = response.data.data.audit_logs;
    } catch {
        errorMessage.value = 'Could not load the reconciliation queue. Please try again.';
    } finally {
        loading.value = false;
    }
}

async function runMatching() {
    running.value = true;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        const response = await axios.post(`/api/businesses/${encodeURIComponent(props.businessId)}/reconciliation/run`);
        const result = response.data.data;
        successMessage.value = `Matching complete: ${result.matched} matched, ${result.needs_review} sent for review, ${result.unmatched} still unmatched.`;
        page.value = 1;
        await loadQueue();
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not run reconciliation. Please try again.';
    } finally {
        running.value = false;
    }
}

async function matchPayment(transaction) {
    matchingTransactionId.value = transaction.id;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        await axios.post(
            `/api/businesses/${encodeURIComponent(props.businessId)}/transactions/${transaction.id}/match`,
            { sale_id: Number(selectedSales.value[transaction.id]), reason: reasons.value[transaction.id] },
        );
        successMessage.value = `Payment ${transaction.transaction_code || `#${transaction.id}`} matched. The action is in the audit log.`;
        delete selectedSales.value[transaction.id];
        delete reasons.value[transaction.id];
        page.value = 1;
        await loadQueue();
    } catch (error) {
        errorMessage.value = error.response?.data?.errors
            ? Object.values(error.response.data.errors).flat().join(' ')
            : error.response?.data?.message || 'Could not match this payment.';
    } finally {
        matchingTransactionId.value = null;
    }
}

onMounted(loadQueue);
watch(dateFilter, () => { page.value = 1; loadQueue(); });
</script>

<template>
    <section class="module-page reconciliation-page">
        <header class="module-header"><div><div class="eyebrow">MATCHING REVIEW</div><h1>Reconciliation</h1><p>Resolve payments that need a closer look.</p></div><button class="submit-button run-matching-button" :disabled="running" @click="runMatching">{{ running ? 'Matching…' : 'Run matching' }}</button></header>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadQueue">Retry</button></div>
        <div v-if="successMessage" class="channel-success" role="status">{{ successMessage }}</div>
        <ModuleDataCharts title="Open payments by status" description="Unmatched and review payments awaiting reconciliation" :bars="queueStatusChart" :slices="queueChannelChart" :currency="currency" format="money" />

        <section class="panel reconciliation-queue-panel">
            <div class="panel-heading"><div><h2>Needs review <span class="queue-count">{{ queuePagination.total }}</span></h2><p>Only exact-amount sales are offered for manual matching.</p></div><button class="refresh-button" @click="loadQueue">Refresh</button></div>
            <div v-if="loading" class="channel-list-state">Loading reconciliation queue…</div>
            <div v-else-if="!queue.length" class="channel-list-state queue-empty">All recent payments are reconciled. New unmatched payments will appear here.</div>
            <div v-else class="reconciliation-list">
                <article v-for="transaction in queue" :key="transaction.id" class="reconciliation-item">
                    <div class="reconciliation-item-heading">
                        <span :class="['status', transaction.status === 'review' ? 'blue' : 'amber']"><i></i>{{ transaction.status === 'review' ? 'Needs review' : 'Unmatched' }}</span>
                        <strong>{{ money(transaction.amount) }}</strong>
                    </div>
                    <div class="reconciliation-item-meta">
                        <strong>{{ transaction.payer_name || 'Customer' }}</strong>
                        <span>{{ transaction.transaction_code || 'No receipt code' }}</span>
                        <span>{{ transaction.payment_channel || 'Unassigned channel' }}</span>
                        <span>{{ localTime(transaction.occurred_at) }}</span>
                    </div>
                    <div v-if="transaction.candidates.length" class="manual-match-form">
                        <label>Choose a matching sale<select v-model="selectedSales[transaction.id]"><option value="" disabled>Select sale</option><option v-for="sale in transaction.candidates" :key="sale.id" :value="String(sale.id)">{{ sale.reference }} · {{ money(sale.amount) }} · {{ sale.customer_name || 'No customer name' }} · {{ localTime(sale.sold_at) }}</option></select></label>
                        <label>Reason for manual match<textarea v-model="reasons[transaction.id]" minlength="5" maxlength="1000" rows="2" placeholder="e.g. Customer reference confirmed from receipt"></textarea></label>
                        <button class="submit-button manual-match-button" :disabled="matchingTransactionId === transaction.id || !selectedSales[transaction.id] || (reasons[transaction.id] || '').trim().length < 5" @click="matchPayment(transaction)">{{ matchingTransactionId === transaction.id ? 'Saving…' : 'Match payment' }}</button>
                    </div>
                    <p v-else class="no-candidates">No unpaired sale with this exact amount was found. Add the sale first, then refresh.</p>
                </article>
            </div>
            <div v-if="queuePagination.total" class="table-footer paginated-table-footer"><span>Showing <strong>{{ (page - 1) * queuePagination.per_page + 1 }}–{{ Math.min(page * queuePagination.per_page, queuePagination.total) }}</strong> of {{ queuePagination.total }} open payments</span><div class="page-controls"><button class="refresh-button" :disabled="page <= 1 || loading" @click="page--; loadQueue()">Previous</button><span>Page {{ page }} of {{ queuePagination.last_page }}</span><button class="refresh-button" :disabled="page >= queuePagination.last_page || loading" @click="page++; loadQueue()">Next</button></div></div>
        </section>

        <section class="panel audit-panel">
            <div class="panel-heading"><div><h2>Recent audit history</h2><p>Automatic decisions and staff corrections</p></div></div>
            <div v-if="!auditLogs.length" class="channel-list-state">Reconciliation decisions will be recorded here.</div>
            <div v-else class="audit-list"><article v-for="entry in auditLogs" :key="entry.id" class="audit-row"><span class="audit-marker"></span><div><strong>{{ auditLabel(entry.event) }} · Payment #{{ entry.subject_id }}</strong><p>{{ entry.reason }}</p><small>{{ entry.actor_id ? 'Team member' : 'TillSync' }} · {{ localTime(entry.created_at) }}</small></div></article></div>
        </section>
    </section>
</template>
