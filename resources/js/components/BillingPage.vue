<script setup>
import axios from 'axios';
import { computed, inject, onMounted, ref } from 'vue';
import ModuleDataCharts from './ModuleDataCharts.vue';

const props = defineProps({ businessId: { type: [Number, String], required: true }, businessName: { type: String, required: true } });
const businessTimezone = inject('businessTimezone', 'UTC');
const subscription = ref(null);
const loading = ref(false);
const errorMessage = ref('');
const statusLabel = computed(() => ({ trial: 'Free trial', trial_ended: 'Trial ended', active: 'Active', past_due: 'Payment overdue', cancelled: 'Cancelled' }[subscription.value?.status] || subscription.value?.status || 'Loading'));
const trialEnd = computed(() => subscription.value?.trial_ends_at ? new Intl.DateTimeFormat('en-KE', { dateStyle: 'long', timeZone: businessTimezone.value }).format(new Date(subscription.value.trial_ends_at)) : 'Not set');
const startedAt = computed(() => subscription.value?.started_at ? new Intl.DateTimeFormat('en-KE', { dateStyle: 'long', timeZone: businessTimezone.value }).format(new Date(subscription.value.started_at)) : 'Not set');
const trialChart = computed(() => {
    const remaining = Math.max(0, Number(subscription.value?.days_remaining || 0));
    const start = Date.parse(subscription.value?.started_at || '');
    const end = Date.parse(subscription.value?.trial_ends_at || '');
    const duration = start && end ? Math.max(remaining, Math.ceil((end - start) / 86400000)) : remaining;
    return { bars: [{ label: 'Days remaining', value: remaining }], slices: [{ label: 'Elapsed', value: Math.max(0, duration - remaining) }, { label: 'Remaining', value: remaining }].filter(item => item.value) };
});

async function loadSubscription() {
    loading.value = true;
    errorMessage.value = '';
    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/subscription`);
        subscription.value = response.data.data;
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not load billing information.';
    } finally {
        loading.value = false;
    }
}

onMounted(loadSubscription);
</script>

<template>
    <section class="module-page billing-page">
        <header class="module-header"><div><div class="eyebrow">ACCOUNT PLAN</div><h1>Subscription & billing</h1><p>View the current subscription status for this business.</p></div></header>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadSubscription">Retry</button></div>
        <section v-if="subscription" class="billing-card-grid">
            <article class="panel billing-plan-card"><div class="panel-heading"><div><h2>Current plan</h2><p>Subscription applies to {{ businessName }}</p></div><span :class="['status', subscription.status === 'trial' ? 'blue' : subscription.status === 'active' ? 'green' : 'amber']"><i></i>{{ statusLabel }}</span></div>
                <div class="billing-plan-name">{{ subscription.plan.name }}</div>
                <div v-if="subscription.status === 'trial'" class="billing-trial-summary"><strong>{{ subscription.days_remaining }} days remaining</strong><span>Trial ends {{ trialEnd }}</span></div>
                <div v-else class="billing-trial-summary"><strong>{{ statusLabel }}</strong><span>Started {{ startedAt }}</span></div>
            </article>
            <article class="panel billing-next-card"><div class="panel-heading"><div><h2>Billing setup</h2><p>Prepare a paid subscription workflow</p></div></div>
                <div class="billing-setup-state"><span class="billing-setup-icon">{{ subscription.currency }}</span><div><strong>Paid plans are not configured</strong><p>TillSync is tracking trial status. Plan pricing and payment collection need to be configured before paid subscriptions can start.</p></div></div>
                <div class="billing-settings-row"><span>Currency</span><strong>{{ subscription.currency }}</strong></div>
                <div class="billing-settings-row"><span>Payment provider</span><strong>{{ subscription.billing_provider || 'Not connected' }}</strong></div>
            </article>
        </section>
        <div v-else-if="loading" class="channel-list-state">Loading subscription…</div>
        <ModuleDataCharts v-if="subscription" title="Trial period" :description="subscription.status === 'trial' ? 'Elapsed and remaining trial days' : `Current plan status: ${statusLabel}`" :bars="trialChart.bars" :slices="trialChart.slices" />
    </section>
</template>
