<script setup>
import axios from 'axios';
import { computed, inject, onMounted, onUnmounted, ref, watch } from 'vue';
import ModuleDataCharts from './ModuleDataCharts.vue';

const props = defineProps({ businessId: { type: [Number, String], required: true }, businessName: { type: String, required: true } });
const businessTimezone = inject('businessTimezone', 'UTC');
const dateFilter = inject('dateFilter', ref('day'));
const subscription = ref(null);
const loading = ref(false);
const errorMessage = ref('');
const paymentError = ref('');
const paymentMessage = ref('');
const phoneNumber = ref('');
const submittingPayment = ref(false);
let paymentPollTimer;
const statusLabel = computed(() => ({ trial: 'Free trial', trial_ended: 'Trial ended', active: 'Active', past_due: 'Payment overdue', cancelled: 'Cancelled' }[subscription.value?.status] || subscription.value?.status || 'Loading'));
const trialEnd = computed(() => subscription.value?.trial_ends_at ? new Intl.DateTimeFormat('en-KE', { dateStyle: 'long', timeZone: businessTimezone.value }).format(new Date(subscription.value.trial_ends_at)) : 'Not set');
const startedAt = computed(() => subscription.value?.started_at ? new Intl.DateTimeFormat('en-KE', { dateStyle: 'long', timeZone: businessTimezone.value }).format(new Date(subscription.value.started_at)) : 'Not set');
const periodEnd = computed(() => subscription.value?.current_period_ends_at ? new Intl.DateTimeFormat('en-KE', { dateStyle: 'long', timeZone: businessTimezone.value }).format(new Date(subscription.value.current_period_ends_at)) : 'Not set');
const trialChart = computed(() => {
    const remaining = Math.max(0, Number(subscription.value?.days_remaining || 0));
    const start = Date.parse(subscription.value?.started_at || '');
    const end = Date.parse(subscription.value?.trial_ends_at || '');
    const duration = start && end ? Math.max(remaining, Math.ceil((end - start) / 86400000)) : remaining;
    return { bars: [{ label: 'Days remaining', value: remaining }], slices: [{ label: 'Elapsed', value: Math.max(0, duration - remaining) }, { label: 'Remaining', value: remaining }].filter(item => item.value) };
});

async function loadSubscription() {
    if (loading.value) return;
    loading.value = true;
    errorMessage.value = '';
    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/subscription`, { params: { range: dateFilter.value } });
        subscription.value = response.data.data;
        if (!phoneNumber.value && subscription.value.payments?.length) {
            phoneNumber.value = subscription.value.payments[0].phone_number;
        }
        window.clearInterval(paymentPollTimer);
        if (subscription.value.payments?.some(payment => payment.status === 'pending')) {
            paymentPollTimer = window.setInterval(loadSubscription, 5000);
        }
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not load billing information.';
    } finally {
        loading.value = false;
    }
}

async function requestPayment() {
    submittingPayment.value = true;
    paymentError.value = '';
    paymentMessage.value = '';
    try {
        const response = await axios.post(`/api/businesses/${encodeURIComponent(props.businessId)}/subscription/payments/stk`, {
            phone_number: phoneNumber.value.trim(),
        });
        paymentMessage.value = response.data.message;
        await loadSubscription();
    } catch (error) {
        paymentError.value = error.response?.data?.errors?.phone_number?.[0]
            || error.response?.data?.message
            || 'We could not start the M-Pesa payment. Please try again.';
    } finally {
        submittingPayment.value = false;
    }
}

onMounted(loadSubscription);
watch(dateFilter, loadSubscription);
onUnmounted(() => window.clearInterval(paymentPollTimer));
</script>

<template>
    <section class="module-page billing-page">
        <header class="module-header"><div><div class="eyebrow">ACCOUNT PLAN</div><h1>Subscription & billing</h1><p>Pay the monthly TillSync subscription from your M-Pesa number.</p></div></header>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadSubscription">Retry</button></div>
        <section v-if="subscription" class="billing-card-grid">
            <article class="panel billing-plan-card"><div class="panel-heading"><div><h2>Current plan</h2><p>Subscription applies to {{ businessName }}</p></div><span :class="['status', subscription.status === 'trial' ? 'blue' : subscription.status === 'active' ? 'green' : 'amber']"><i></i>{{ statusLabel }}</span></div>
                <div class="billing-plan-name">{{ subscription.plan.name }}</div>
                <div v-if="subscription.status === 'trial'" class="billing-trial-summary"><strong>{{ subscription.days_remaining }} days remaining</strong><span>Trial ends {{ trialEnd }}</span></div>
                <div v-else class="billing-trial-summary"><strong>{{ statusLabel }}</strong><span>Started {{ startedAt }}</span><span v-if="subscription.current_period_ends_at">Paid through {{ periodEnd }}</span></div>
            </article>
            <article class="panel billing-next-card"><div class="panel-heading"><div><h2>Monthly payment</h2><p>Secure payment request through M-Pesa STK Push</p></div></div>
                <div v-if="subscription.monthly_plan_active" class="billing-price-block"><span>Monthly subscription</span><strong>KSh {{ Number(subscription.monthly_amount_kes).toLocaleString('en-KE') }}</strong></div>
                <div v-else class="billing-setup-state"><span class="billing-setup-icon">{{ subscription.currency }}</span><div><strong>Monthly pricing is not set yet</strong><p>TillSync will show the payment option here after an administrator sets the monthly amount.</p></div></div>
                <form v-if="subscription.monthly_plan_active" class="billing-payment-form" @submit.prevent="requestPayment">
                    <label for="subscription-phone">M-Pesa phone number</label>
                    <input id="subscription-phone" v-model="phoneNumber" type="tel" inputmode="tel" autocomplete="tel" placeholder="0712 345 678" maxlength="24" required>
                    <button class="submit-button" type="submit" :disabled="submittingPayment">{{ submittingPayment ? 'Sending request…' : 'Pay monthly subscription' }}</button>
                    <p class="billing-payment-help">An M-Pesa prompt will appear on this phone. Approve it with your PIN. Your subscription renews for one month after payment is confirmed.</p>
                </form>
                <div v-if="paymentMessage" class="channel-success" role="status">{{ paymentMessage }}</div>
                <div v-if="paymentError" class="dashboard-error" role="alert">{{ paymentError }}</div>
                <div class="billing-settings-row"><span>Currency</span><strong>KES</strong></div>
                <div class="billing-settings-row"><span>Payment method</span><strong>M-Pesa STK Push</strong></div>
            </article>
        </section>
        <div v-else-if="loading" class="channel-list-state">Loading subscription…</div>
        <section v-if="subscription?.payments?.length" class="panel billing-payment-history">
            <div class="panel-heading"><div><h2>Payment history</h2><p>Recent M-Pesa requests and confirmation results.</p></div><button class="refresh-button" :disabled="loading" @click="loadSubscription">{{ loading ? 'Refreshing…' : 'Refresh status' }}</button></div>
            <div class="billing-payment-list">
                <article v-for="payment in subscription.payments" :key="payment.id" class="billing-payment-row">
                    <div><strong>KSh {{ Number(payment.amount_kes).toLocaleString('en-KE') }}</strong><small>{{ payment.phone_number }} · {{ payment.created_at ? new Intl.DateTimeFormat('en-KE', { dateStyle: 'medium', timeStyle: 'short', timeZone: businessTimezone }).format(new Date(payment.created_at)) : '' }}</small><small v-if="payment.result_description && payment.status === 'failed'">{{ payment.result_description }}</small></div>
                    <div class="billing-payment-result"><span :class="['subscription-payment-status', payment.status]">{{ payment.status === 'paid' ? 'Paid' : payment.status === 'pending' ? 'Awaiting payment' : 'Failed' }}</span><small v-if="payment.mpesa_receipt">{{ payment.mpesa_receipt }}</small></div>
                </article>
            </div>
        </section>
        <ModuleDataCharts v-if="subscription" title="Trial period" :description="subscription.status === 'trial' ? 'Elapsed and remaining trial days' : `Current plan status: ${statusLabel}`" :bars="trialChart.bars" :slices="trialChart.slices" />
    </section>
</template>
