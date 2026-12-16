<script setup>
import axios from 'axios';
import { computed, inject, onMounted, ref, watch } from 'vue';
import CorrectionForm from './CorrectionForm.vue';
import ModuleDataCharts from './ModuleDataCharts.vue';

defineEmits(['open-channels']);

const props = defineProps({ businessId: { type: [Number, String], required: true }, currency: { type: String, required: true }, userRole: { type: String, default: 'cashier' } });
const businessTimezone = inject('businessTimezone', 'UTC');
const dateFilter = inject('dateFilter', ref('day'));
const canCorrect = computed(() => ['owner', 'manager', 'accountant'].includes(props.userRole));
const transactions = ref([]);
const page = ref(1);
const lastPage = ref(1);
const perPage = ref(25);
const totalTransactions = ref(0);
const channels = ref([]);
const loading = ref(false);
const saving = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const correctionTarget = ref(null);
const selectedTransactionId = ref('');
const newIdempotencyKey = () => globalThis.crypto?.randomUUID?.() || `tillsync-${Date.now()}-${Math.random().toString(16).slice(2)}`;
const idempotencyKey = ref(newIdempotencyKey());

function nairobiDateTime() {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: businessTimezone.value, year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(new Date()).reduce((result, part) => ({ ...result, [part.type]: part.value }), {});

    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

const form = ref({ payment_channel_id: '', transaction_code: '', amount: '', payer_name: '', payer_phone: '', occurred_at: nairobiDateTime() });
const money = value => new Intl.NumberFormat('en-KE', {
    style: 'currency', currency: props.currency, maximumFractionDigits: 0,
}).format(Number(value || 0));
const localTime = value => new Intl.DateTimeFormat('en-KE', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: businessTimezone.value,
}).format(new Date(value));
const statusTone = status => ({ matched: 'green', unmatched: 'amber', review: 'blue', duplicate: 'red', voided: 'red' }[status] || 'blue');
const statusLabel = status => ({ matched: 'Matched', unmatched: 'Unmatched', review: 'Review', duplicate: 'Duplicate' }[status] || status);
const transactionStatusChart = computed(() => ['matched', 'unmatched', 'review', 'duplicate'].map(status => ({ label: statusLabel(status), value: transactions.value.filter(item => item.status === status && !item.correction).reduce((sum, item) => sum + Number(item.amount || 0), 0) })).filter(item => item.value));
const transactionChannelChart = computed(() => [...new Set(transactions.value.filter(item => !item.correction).map(item => item.payment_channel?.name || 'Unassigned'))].map(label => ({ label, value: transactions.value.filter(item => !item.correction && (item.payment_channel?.name || 'Unassigned') === label).reduce((sum, item) => sum + Number(item.amount || 0), 0) })).filter(item => item.value));

function prepareTransactionCorrection() {
    const transaction = transactions.value.find(item => String(item.id) === String(selectedTransactionId.value));
    if (transaction) correctionTarget.value = { id: transaction.id, label: `payment ${transaction.transaction_code || transaction.external_id || transaction.id}` };
}

async function loadTransactions() {
    loading.value = true;
    errorMessage.value = '';

    try {
        const [transactionResponse, channelResponse] = await Promise.all([
            axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/transactions`, { params: { page: page.value, range: dateFilter.value } }),
            axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/payment-channels`, { params: { all: true } }),
        ]);
        transactions.value = transactionResponse.data.data;
        page.value = transactionResponse.data.current_page;
        lastPage.value = transactionResponse.data.last_page;
        perPage.value = transactionResponse.data.per_page;
        totalTransactions.value = transactionResponse.data.total;
        channels.value = channelResponse.data.data.filter(channel => channel.is_active);
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not load transactions or payment channels. Please try again.';
    } finally {
        loading.value = false;
    }
}

async function saveTransaction() {
    saving.value = true;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        const response = await axios.post(
            `/api/businesses/${encodeURIComponent(props.businessId)}/transactions`,
            {
                ...form.value,
                payment_channel_id: Number(form.value.payment_channel_id),
                amount: Number(form.value.amount),
                occurred_at: `${form.value.occurred_at.replace('T', ' ')}:00`,
                payer_name: form.value.payer_name.trim() || null,
                payer_phone: form.value.payer_phone.trim() || null,
            },
            { headers: { 'Idempotency-Key': idempotencyKey.value } },
        );
        page.value = 1;
        form.value = { payment_channel_id: '', transaction_code: '', amount: '', payer_name: '', payer_phone: '', occurred_at: nairobiDateTime() };
        idempotencyKey.value = newIdempotencyKey();
        successMessage.value = response.data.data.status === 'matched'
            ? 'Payment saved and matched to a sale.'
            : 'Payment saved. Check its reconciliation status below.';
        await loadTransactions();
    } catch (error) {
        errorMessage.value = error.response?.data?.errors
            ? Object.values(error.response.data.errors).flat().join(' ')
            : error.response?.data?.message || 'Could not save this payment.';
    } finally {
        saving.value = false;
    }
}

onMounted(loadTransactions);
watch(dateFilter, () => { page.value = 1; loadTransactions(); });
</script>

<template>
    <section class="module-page">
        <header class="module-header"><div><div class="eyebrow">PAYMENT RECORDS</div><h1>Transactions</h1><p>Record a payment or review incoming M-Pesa, bank, and cash activity.</p></div><span class="module-count">{{ transactions.length }} recent</span></header>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadTransactions">Retry</button></div>
        <div v-if="successMessage" class="channel-success" role="status">{{ successMessage }}</div>
        <ModuleDataCharts title="Payments by status" description="Amount distribution across the loaded transactions" :bars="transactionStatusChart" :slices="transactionChannelChart" :currency="currency" format="money" />
        <section v-if="canCorrect && transactions.some(transaction => !transaction.correction)" class="panel correction-picker"><label>Correct an incorrectly recorded payment<select v-model="selectedTransactionId"><option value="" disabled>Select a payment</option><option v-for="transaction in transactions.filter(item => !item.correction)" :key="transaction.id" :value="String(transaction.id)">{{ transaction.transaction_code || transaction.external_id || `Payment ${transaction.id}` }} · {{ money(transaction.amount) }}</option></select></label><button class="void-record-button" :disabled="!selectedTransactionId" @click="prepareTransactionCorrection">Void payment</button></section>
        <CorrectionForm v-if="correctionTarget" :business-id="businessId" resource="transactions" :record-id="correctionTarget.id" :record-label="correctionTarget.label" @cancel="correctionTarget = null" @completed="correctionTarget = null; selectedTransactionId = ''; successMessage = 'Payment voided. Its original record remains in history.'; loadTransactions()" />
        <div v-if="transactions.some(transaction => transaction.correction)" class="voided-items"><strong>Voided payments:</strong> <span v-for="transaction in transactions.filter(item => item.correction)" :key="transaction.id">{{ transaction.transaction_code || transaction.external_id }} · {{ transaction.correction.reason }}</span></div>
        <div class="financial-workspace-grid">
            <section class="panel record-form-panel"><div class="panel-heading"><div><h2>Record a payment</h2><p>Duplicate requests are protected with an idempotency key.</p></div></div>
                <form v-if="channels.length" class="record-form" @submit.prevent="saveTransaction">
                    <label>Payment channel<select v-model="form.payment_channel_id" required><option value="" disabled>Select a channel</option><option v-for="channel in channels" :key="channel.id" :value="String(channel.id)">{{ channel.name }}</option></select></label>
                    <label>Transaction code<input v-model="form.transaction_code" maxlength="64" placeholder="M-Pesa receipt or reference" required></label>
                    <label>Amount ({{ currency }})<input v-model="form.amount" type="number" min="1" max="999999999999" step="1" placeholder="0" required></label>
                    <label>Payer name <span class="optional-label">Optional</span><input v-model="form.payer_name" maxlength="160" placeholder="Customer name"></label>
                    <label>Phone number <span class="optional-label">Optional</span><input v-model="form.payer_phone" maxlength="20" placeholder="2547XXXXXXXX"></label>
                    <label>Date and time<input v-model="form.occurred_at" type="datetime-local" required></label>
                    <p class="channel-form-note">Payments match against unpaired sales. Corrections append a reasoned void while preserving the original record.</p>
                    <button class="submit-button" type="submit" :disabled="saving">{{ saving ? 'Saving…' : 'Save payment' }}</button>
                </form>
                <div v-else class="channel-list-state">Add an active payment channel before recording a payment. <button class="inline-link" @click="$emit('open-channels')">Manage channels</button></div>
            </section>
            <section class="panel records-list-panel"><div class="panel-heading"><div><h2>Recent transactions</h2><p>Incoming funds and their reconciliation status</p></div><button class="refresh-button" @click="loadTransactions">Refresh</button></div>
                <div class="table-scroll"><table><thead><tr><th>CODE</th><th>PAYER</th><th>CHANNEL</th><th>TIME</th><th>AMOUNT</th><th>STATUS</th></tr></thead><tbody>
                    <tr v-for="transaction in transactions" :key="transaction.id"><td class="code">{{ transaction.transaction_code || transaction.external_id || '—' }}</td><td>{{ transaction.payer_name || '—' }}</td><td>{{ transaction.payment_channel?.name || 'Unassigned' }}</td><td class="time-cell">{{ localTime(transaction.occurred_at) }}</td><td class="amount-cell">{{ money(transaction.amount) }}</td><td><span :class="['status', statusTone(transaction.correction ? 'voided' : transaction.status)]"><i></i>{{ transaction.correction ? 'Voided' : statusLabel(transaction.status) }}</span><small v-if="transaction.sale" class="matched-sale">Sale {{ transaction.sale.reference }}</small></td></tr>
                    <tr v-if="!loading && !transactions.length"><td colspan="6" class="empty-state">No transactions recorded yet.</td></tr>
                    <tr v-if="loading"><td colspan="6" class="empty-state">Loading transactions…</td></tr>
                </tbody></table></div>
                <div class="table-footer paginated-table-footer"><span>Showing <strong>{{ totalTransactions ? (page - 1) * perPage + 1 : 0 }}–{{ Math.min(page * perPage, totalTransactions) }}</strong> of {{ totalTransactions }} transactions</span><div class="page-controls"><button class="refresh-button" :disabled="page <= 1 || loading" @click="page--; loadTransactions()">Previous</button><span>Page {{ page }} of {{ lastPage }}</span><button class="refresh-button" :disabled="page >= lastPage || loading" @click="page++; loadTransactions()">Next</button></div></div>
            </section>
        </div>
    </section>
</template>
