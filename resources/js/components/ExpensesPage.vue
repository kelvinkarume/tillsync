<script setup>
import axios from 'axios';
import { computed, onMounted, ref, watch } from 'vue';
import CorrectionForm from './CorrectionForm.vue';
import ModuleDataCharts from './ModuleDataCharts.vue';

const emit = defineEmits(['open-channels']);
const props = defineProps({ businessId: { type: [Number, String], required: true }, currency: { type: String, default: 'KES' }, userRole: { type: String, default: 'cashier' } });
const canCorrect = computed(() => ['owner', 'manager', 'accountant'].includes(props.userRole));
const expenseData = ref({ summary: { count: 0, total: 0 }, expenses: [] });
const channels = ref([]);
const period = ref('month');
const page = ref(1);
const expensePagination = ref({ current_page: 1, last_page: 1, per_page: 25, total: 0 });
const loading = ref(false);
const saving = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const correctionTarget = ref(null);
const selectedExpenseId = ref('');

function nairobiDateTime() {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Africa/Nairobi', year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(new Date()).reduce((result, part) => ({ ...result, [part.type]: part.value }), {});

    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

const form = ref({ category: 'supplies', description: '', amount: '', payment_channel_id: '', receipt_reference: '', incurred_at: nairobiDateTime() });
const categories = [
    { value: 'rent', label: 'Rent' }, { value: 'utilities', label: 'Utilities' },
    { value: 'salaries', label: 'Salaries and wages' }, { value: 'supplies', label: 'Stock and supplies' },
    { value: 'transport', label: 'Transport' }, { value: 'fees', label: 'Fees and charges' },
    { value: 'maintenance', label: 'Maintenance' }, { value: 'other', label: 'Other' },
];
const summary = computed(() => expenseData.value.summary);
const expenses = computed(() => expenseData.value.expenses);
const money = value => new Intl.NumberFormat('en-KE', {
    style: 'currency', currency: props.currency, maximumFractionDigits: 0,
}).format(Number(value || 0));
const localTime = value => new Intl.DateTimeFormat('en-KE', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'Africa/Nairobi',
}).format(new Date(value));
const categoryName = value => categories.find(category => category.value === value)?.label || value;
const expenseCategoryChart = computed(() => categories.map(category => ({ label: category.label, value: expenses.value.filter(expense => expense.category === category.value && !expense.correction).reduce((sum, expense) => sum + Number(expense.amount || 0), 0) })).filter(item => item.value));
const expenseChannelChart = computed(() => [...new Set(expenses.value.filter(expense => !expense.correction).map(expense => expense.payment_channel?.name || 'Unassigned'))].map(label => ({ label, value: expenses.value.filter(expense => !expense.correction && (expense.payment_channel?.name || 'Unassigned') === label).reduce((sum, expense) => sum + Number(expense.amount || 0), 0) })).filter(item => item.value));

function prepareExpenseCorrection() {
    const expense = expenses.value.find(item => String(item.id) === String(selectedExpenseId.value));
    if (expense) correctionTarget.value = { id: expense.id, label: `expense: ${expense.description}` };
}

async function loadExpenses() {
    loading.value = true;
    errorMessage.value = '';

    try {
        const [expenseResponse, channelResponse] = await Promise.all([
            axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/expenses`, { params: { period: period.value, page: page.value } }),
            axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/payment-channels`),
        ]);
        const payload = expenseResponse.data.data;
        expenseData.value = { ...payload, expenses: payload.expenses.data };
        expensePagination.value = payload.expenses;
        page.value = payload.expenses.current_page;
        channels.value = channelResponse.data.data.filter(channel => channel.is_active);
    } catch {
        errorMessage.value = 'Could not load expenses and payment channels. Please try again.';
    } finally {
        loading.value = false;
    }
}

async function saveExpense() {
    saving.value = true;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        await axios.post(`/api/businesses/${encodeURIComponent(props.businessId)}/expenses`, {
            ...form.value,
            amount: Number(form.value.amount),
            payment_channel_id: Number(form.value.payment_channel_id),
            incurred_at: `${form.value.incurred_at.replace('T', ' ')}:00`,
            receipt_reference: form.value.receipt_reference.trim() || null,
        });
        page.value = 1;
        form.value = { category: 'supplies', description: '', amount: '', payment_channel_id: '', receipt_reference: '', incurred_at: nairobiDateTime() };
        successMessage.value = 'Expense saved and added to the audit log.';
        await loadExpenses();
    } catch (error) {
        errorMessage.value = error.response?.data?.errors
            ? Object.values(error.response.data.errors).flat().join(' ')
            : error.response?.data?.message || 'Could not save this expense.';
    } finally {
        saving.value = false;
    }
}

onMounted(loadExpenses);
watch(period, () => { page.value = 1; loadExpenses(); });
</script>

<template>
    <section class="module-page expenses-page">
        <header class="module-header"><div><div class="eyebrow">CASH & EXPENSES</div><h1>Expenses</h1><p>Record business spending by category and payment channel.</p></div><select v-model="period" class="period-select"><option value="today">Today</option><option value="week">This week</option><option value="month">This month</option></select></header>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadExpenses">Retry</button></div>
        <div v-if="successMessage" class="channel-success" role="status">{{ successMessage }}</div>
        <ModuleDataCharts title="Expenses by category" :description="`Loaded records for ${period === 'today' ? 'today' : period === 'week' ? 'this week' : 'this month'}`" :bars="expenseCategoryChart" :slices="expenseChannelChart" :currency="currency" format="money" />
        <section v-if="canCorrect && expenses.some(expense => !expense.correction)" class="panel correction-picker"><label>Correct an incorrectly recorded expense<select v-model="selectedExpenseId"><option value="" disabled>Select an expense</option><option v-for="expense in expenses.filter(item => !item.correction)" :key="expense.id" :value="String(expense.id)">{{ expense.description }} · {{ money(expense.amount) }}</option></select></label><button class="void-record-button" :disabled="!selectedExpenseId" @click="prepareExpenseCorrection">Void expense</button></section>
        <CorrectionForm v-if="correctionTarget" :business-id="businessId" resource="expenses" :record-id="correctionTarget.id" :record-label="correctionTarget.label" @cancel="correctionTarget = null" @completed="correctionTarget = null; selectedExpenseId = ''; successMessage = 'Expense voided. Its original record remains in history.'; loadExpenses()" />
        <div v-if="expenses.some(expense => expense.correction)" class="voided-items"><strong>Voided expenses:</strong> <span v-for="expense in expenses.filter(item => item.correction)" :key="expense.id">{{ expense.description }} · {{ expense.correction.reason }}</span></div>
        <section class="expense-summary-grid">
            <article class="metric-card"><div class="metric-top"><span>Expenses recorded</span><span class="metric-icon peach">−</span></div><div class="metric-value">{{ money(summary.total) }}</div><div class="metric-foot"><span>{{ summary.count }} records</span><span>{{ period === 'today' ? 'today' : period === 'week' ? 'this week' : 'this month' }}</span></div></article>
            <article class="metric-card"><div class="metric-top"><span>Active payment channels</span><span class="metric-icon mint">P</span></div><div class="metric-value">{{ channels.length }}</div><div class="metric-foot"><span>Available for expense records</span><button class="inline-link" @click="emit('open-channels')">Manage channels</button></div></article>
        </section>
        <div class="financial-workspace-grid expense-workspace-grid">
            <section class="panel record-form-panel"><div class="panel-heading"><div><h2>Record an expense</h2><p>Enter amounts in {{ currency }}.</p></div></div>
                <form v-if="channels.length" class="record-form" @submit.prevent="saveExpense">
                    <label>Category<select v-model="form.category" required><option v-for="category in categories" :key="category.value" :value="category.value">{{ category.label }}</option></select></label>
                    <label>Description<input v-model="form.description" maxlength="180" placeholder="What was this expense for?" required></label>
                    <label>Amount ({{ currency }})<input v-model="form.amount" type="number" min="1" max="999999999999" step="1" placeholder="0" required></label>
                    <label>Paid from<select v-model="form.payment_channel_id" required><option value="" disabled>Select a payment channel</option><option v-for="channel in channels" :key="channel.id" :value="String(channel.id)">{{ channel.name }}</option></select></label>
                    <label>Receipt reference <span class="optional-label">Optional</span><input v-model="form.receipt_reference" maxlength="100" placeholder="Receipt or invoice number"></label>
                    <label>Date and time<input v-model="form.incurred_at" type="datetime-local" required></label>
                    <p class="channel-form-note">Corrections append a reasoned void while preserving the original expense record.</p>
                    <button class="submit-button" type="submit" :disabled="saving">{{ saving ? 'Saving…' : 'Save expense' }}</button>
                </form>
                <div v-else class="channel-list-state">Add a payment channel before recording expenses. <button class="inline-link" @click="emit('open-channels')">Manage channels</button></div>
            </section>
            <section class="panel records-list-panel"><div class="panel-heading"><div><h2>Recent expenses</h2><p>Latest entries in this period</p></div><button class="refresh-button" @click="loadExpenses">Refresh</button></div>
                <div class="table-scroll"><table><thead><tr><th>CATEGORY</th><th>DESCRIPTION</th><th>PAID FROM</th><th>DATE</th><th>AMOUNT</th></tr></thead><tbody>
                    <tr v-for="expense in expenses" :key="expense.id"><td>{{ categoryName(expense.category) }}</td><td><strong>{{ expense.description }}</strong><small v-if="expense.receipt_reference" class="matched-sale">Receipt {{ expense.receipt_reference }}</small></td><td>{{ expense.payment_channel?.name || '—' }}</td><td class="time-cell">{{ localTime(expense.incurred_at) }}</td><td class="amount-cell">{{ money(expense.amount) }}</td></tr>
                    <tr v-if="!loading && !expenses.length"><td colspan="5" class="empty-state">No expenses recorded for this period.</td></tr>
                    <tr v-if="loading"><td colspan="5" class="empty-state">Loading expenses…</td></tr>
                </tbody></table></div>
                <div class="table-footer paginated-table-footer"><span>Showing <strong>{{ expensePagination.total ? (page - 1) * expensePagination.per_page + 1 : 0 }}–{{ Math.min(page * expensePagination.per_page, expensePagination.total) }}</strong> of {{ expensePagination.total }} expenses for this period</span><div class="page-controls"><button class="refresh-button" :disabled="page <= 1 || loading" @click="page--; loadExpenses()">Previous</button><span>Page {{ page }} of {{ expensePagination.last_page }}</span><button class="refresh-button" :disabled="page >= expensePagination.last_page || loading" @click="page++; loadExpenses()">Next</button></div></div>
            </section>
        </div>
    </section>
</template>
