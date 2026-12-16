<script setup>
import axios from 'axios';
import { computed, inject, onMounted, ref, watch } from 'vue';
import CorrectionForm from './CorrectionForm.vue';
import ModuleDataCharts from './ModuleDataCharts.vue';

const props = defineProps({ businessId: { type: [Number, String], required: true }, currency: { type: String, required: true }, userRole: { type: String, default: 'cashier' } });
const businessTimezone = inject('businessTimezone', 'UTC');
const dateFilter = inject('dateFilter', ref('day'));
const canCorrect = computed(() => ['owner', 'manager', 'accountant'].includes(props.userRole));
const sales = ref([]);
const page = ref(1);
const lastPage = ref(1);
const perPage = ref(25);
const totalSales = ref(0);
const loading = ref(false);
const saving = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const correctionTarget = ref(null);
const selectedSaleId = ref('');

function nairobiDateTime() {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: businessTimezone.value, year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(new Date()).reduce((result, part) => ({ ...result, [part.type]: part.value }), {});

    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

const form = ref({ reference: '', amount: '', customer_name: '', sold_at: nairobiDateTime() });
const money = value => new Intl.NumberFormat('en-KE', {
    style: 'currency', currency: props.currency, maximumFractionDigits: 0,
}).format(Number(value || 0));
const localTime = value => new Intl.DateTimeFormat('en-KE', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: businessTimezone.value,
}).format(new Date(value));
const matchStatus = sale => sale.correction ? 'Voided' : sale.financial_transactions?.some(transaction => transaction.status === 'matched' && !transaction.correction) ? 'Matched' : 'Unmatched';
const saleChart = computed(() => ['Matched', 'Unmatched', 'Voided'].map(label => ({ label, value: sales.value.filter(sale => matchStatus(sale) === label).reduce((sum, sale) => sum + Number(sale.amount || 0), 0) })));
const saleStatusChart = computed(() => ['Matched', 'Unmatched', 'Voided'].map(label => ({ label, value: sales.value.filter(sale => matchStatus(sale) === label).length })).filter(item => item.value));
function prepareSaleCorrection() {
    const sale = sales.value.find(item => String(item.id) === String(selectedSaleId.value));
    if (sale) correctionTarget.value = { id: sale.id, label: `sale ${sale.reference}` };
}

async function loadSales() {
    loading.value = true;
    errorMessage.value = '';

    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/sales`, { params: { page: page.value, range: dateFilter.value } });
        sales.value = response.data.data;
        page.value = response.data.current_page;
        lastPage.value = response.data.last_page;
        perPage.value = response.data.per_page;
        totalSales.value = response.data.total;
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not load sales. Please try again.';
    } finally {
        loading.value = false;
    }
}

async function saveSale() {
    saving.value = true;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        await axios.post(`/api/businesses/${encodeURIComponent(props.businessId)}/sales`, {
            ...form.value,
            amount: Number(form.value.amount),
            sold_at: `${form.value.sold_at.replace('T', ' ')}:00`,
            customer_name: form.value.customer_name.trim() || null,
        });
        page.value = 1;
        form.value = { reference: '', amount: '', customer_name: '', sold_at: nairobiDateTime() };
        successMessage.value = 'Sale saved. TillSync checked for a matching payment.';
        await loadSales();
    } catch (error) {
        errorMessage.value = error.response?.data?.errors
            ? Object.values(error.response.data.errors).flat().join(' ')
            : error.response?.data?.message || 'Could not save this sale.';
    } finally {
        saving.value = false;
    }
}

onMounted(loadSales);
watch(dateFilter, () => { page.value = 1; loadSales(); });
</script>

<template>
    <section class="module-page">
        <header class="module-header"><div><div class="eyebrow">SALES RECORDS</div><h1>Sales</h1><p>Record a sale and TillSync will look for a matching payment.</p></div><span class="module-count">{{ sales.length }} recent</span></header>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadSales">Retry</button></div>
        <div v-if="successMessage" class="channel-success" role="status">{{ successMessage }}</div>
        <ModuleDataCharts title="Sales by payment status" description="Amounts in the recent sales loaded for this business" :bars="saleChart" :slices="saleStatusChart" :currency="currency" format="money" />
        <section v-if="canCorrect && sales.some(sale => !sale.correction)" class="panel correction-picker"><label>Correct an incorrectly recorded sale<select v-model="selectedSaleId"><option value="" disabled>Select a sale</option><option v-for="sale in sales.filter(item => !item.correction)" :key="sale.id" :value="String(sale.id)">{{ sale.reference }} · {{ money(sale.amount) }}</option></select></label><button class="void-record-button" :disabled="!selectedSaleId" @click="prepareSaleCorrection">Void sale</button></section>
        <CorrectionForm v-if="correctionTarget" :business-id="businessId" resource="sales" :record-id="correctionTarget.id" :record-label="correctionTarget.label" @cancel="correctionTarget = null" @completed="correctionTarget = null; selectedSaleId = ''; successMessage = 'Sale voided. Its original record remains in history.'; loadSales()" />
        <div v-if="sales.some(sale => sale.correction)" class="voided-items"><strong>Voided sales:</strong> <span v-for="sale in sales.filter(item => item.correction)" :key="sale.id">{{ sale.reference }} · {{ sale.correction.reason }}</span></div>
        <div class="financial-workspace-grid">
            <section class="panel record-form-panel"><div class="panel-heading"><div><h2>Record a sale</h2><p>Amounts are entered in {{ currency }}.</p></div></div>
                <form class="record-form" @submit.prevent="saveSale">
                    <label>Sale reference<input v-model="form.reference" maxlength="100" placeholder="e.g. INV-1042" required></label>
                    <label>Amount ({{ currency }})<input v-model="form.amount" type="number" min="1" max="999999999999" step="1" placeholder="0" required></label>
                    <label>Customer name <span class="optional-label">Optional</span><input v-model="form.customer_name" maxlength="160" placeholder="Customer name"></label>
                    <label>Date and time<input v-model="form.sold_at" type="datetime-local" required></label>
                    <p class="channel-form-note">Use a unique reference for each sale. Corrections append a reasoned void while preserving the original record.</p>
                    <button class="submit-button" type="submit" :disabled="saving">{{ saving ? 'Saving…' : 'Save sale' }}</button>
                </form>
            </section>
            <section class="panel records-list-panel"><div class="panel-heading"><div><h2>Recent sales</h2><p>Latest sales for this business</p></div><button class="refresh-button" @click="loadSales">Refresh</button></div>
                <div class="table-scroll"><table><thead><tr><th>REFERENCE</th><th>CUSTOMER</th><th>RECORDED</th><th>AMOUNT</th><th>PAYMENT</th></tr></thead><tbody>
                    <tr v-for="sale in sales" :key="sale.id"><td class="code">{{ sale.reference }}</td><td>{{ sale.customer_name || '—' }}</td><td class="time-cell">{{ localTime(sale.sold_at) }}</td><td class="amount-cell">{{ money(sale.amount) }}</td><td><span :class="['status', matchStatus(sale) === 'Matched' ? 'green' : 'amber']"><i></i>{{ matchStatus(sale) }}</span></td></tr>
                    <tr v-if="!loading && !sales.length"><td colspan="5" class="empty-state">No sales recorded yet.</td></tr>
                    <tr v-if="loading"><td colspan="5" class="empty-state">Loading sales…</td></tr>
                </tbody></table></div>
                <div class="table-footer paginated-table-footer"><span>Showing <strong>{{ totalSales ? (page - 1) * perPage + 1 : 0 }}–{{ Math.min(page * perPage, totalSales) }}</strong> of {{ totalSales }} sales</span><div class="page-controls"><button class="refresh-button" :disabled="page <= 1 || loading" @click="page--; loadSales()">Previous</button><span>Page {{ page }} of {{ lastPage }}</span><button class="refresh-button" :disabled="page >= lastPage || loading" @click="page++; loadSales()">Next</button></div></div>
            </section>
        </div>
    </section>
</template>
