<script setup>
import axios from 'axios';
import { inject, onMounted, ref, watch } from 'vue';
import { computed } from 'vue';
import ModuleDataCharts from './ModuleDataCharts.vue';

const props = defineProps({ businessId: { type: [Number, String], required: true } });
const businessTimezone = inject('businessTimezone', 'UTC');
const entries = ref([]);
const events = ref([]);
const event = ref('');
const from = ref('');
const to = ref('');
const page = ref(1);
const lastPage = ref(1);
const total = ref(0);
const loading = ref(false);
const errorMessage = ref('');
const eventNames = {
    'transaction.auto_matched': 'Payment automatically matched',
    'transaction.flagged_for_review': 'Payment flagged for review',
    'transaction.manually_matched': 'Payment manually matched',
    'expense.recorded': 'Expense recorded',
    'daily_closing.recorded': 'Daily closing recorded',
    'team_member.added': 'Team member added',
    'team_member.role_updated': 'Team member role updated',
    'team_member.removed': 'Team member removed',
    'business.settings_updated': 'Business settings updated',
};
const dateTime = value => value ? new Intl.DateTimeFormat('en-KE', { dateStyle: 'medium', timeStyle: 'short', timeZone: businessTimezone.value }).format(new Date(value)) : 'Unknown time';
const pretty = value => JSON.stringify(value, null, 2);
const activityChart = computed(() => [...new Set(entries.value.map(entry => entry.event))].map(event => ({ label: eventNames[event] || event, value: entries.value.filter(entry => entry.event === event).length })).sort((a, b) => b.value - a.value));
const activityActorChart = computed(() => [...new Set(entries.value.map(entry => entry.actor_name || 'System'))].map(label => ({ label, value: entries.value.filter(entry => (entry.actor_name || 'System') === label).length })).sort((a, b) => b.value - a.value).slice(0, 6));

async function loadEntries(reset = true) {
    if (reset) page.value = 1;
    loading.value = true;
    errorMessage.value = '';
    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/activity-log`, {
            params: { event: event.value || undefined, from: from.value || undefined, to: to.value || undefined, page: page.value },
        });
        entries.value = reset ? response.data.data : [...entries.value, ...response.data.data];
        events.value = response.data.filters.events;
        lastPage.value = response.data.meta.last_page;
        total.value = response.data.meta.total;
    } catch (error) {
        errorMessage.value = error.response?.data?.errors
            ? Object.values(error.response.data.errors).flat().join(' ')
            : error.response?.data?.message || 'Could not load the activity log.';
    } finally {
        loading.value = false;
    }
}

async function loadOlder() {
    if (page.value >= lastPage.value || loading.value) return;
    page.value += 1;
    await loadEntries(false);
}

function clearFilters() {
    event.value = '';
    from.value = '';
    to.value = '';
}

onMounted(() => loadEntries());
watch([event, from, to], () => loadEntries());
</script>

<template>
    <section class="module-page activity-log-page">
        <header class="module-header"><div><div class="eyebrow">BUSINESS CONTROLS</div><h1>Activity log</h1><p>Auditable record of reconciliation and business changes.</p></div><span class="module-count">{{ total }} entries</span></header>
        <div class="audit-filters"><label>Event<select v-model="event"><option value="">All events</option><option v-for="name in events" :key="name" :value="name">{{ eventNames[name] || name }}</option></select></label><label>From<input v-model="from" type="date"></label><label>To<input v-model="to" type="date"></label><button class="refresh-button" @click="clearFilters">Clear filters</button></div>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadEntries">Retry</button></div>
        <ModuleDataCharts title="Activity by event" description="Distribution in the currently loaded audit entries" :bars="activityChart" :slices="activityActorChart" />
        <article class="panel audit-page-panel"><div v-if="loading && !entries.length" class="channel-list-state">Loading activity…</div>
            <div v-else-if="!entries.length" class="channel-list-state">No activity matches these filters.</div>
            <div v-else class="audit-page-list"><article v-for="entry in entries" :key="entry.id" class="audit-page-entry">
                <span class="audit-marker"></span><div class="audit-page-content"><header><strong>{{ eventNames[entry.event] || entry.event }}</strong><time>{{ dateTime(entry.created_at) }}</time></header>
                    <p>{{ entry.reason || 'Business activity recorded.' }}</p><div class="audit-page-meta"><span>By <strong>{{ entry.actor_name }}</strong></span><span>{{ entry.subject_type }} #{{ entry.subject_id }}</span></div>
                    <details v-if="entry.before_state || entry.after_state"><summary>View recorded details</summary><div class="audit-state-grid"><div v-if="entry.before_state"><small>Previous</small><pre>{{ pretty(entry.before_state) }}</pre></div><div v-if="entry.after_state"><small>Recorded</small><pre>{{ pretty(entry.after_state) }}</pre></div></div></details>
                </div>
            </article></div>
            <div class="audit-page-footer"><span>Showing {{ entries.length }} of {{ total }} entries</span><button v-if="page < lastPage" class="refresh-button" :disabled="loading" @click="loadOlder">{{ loading ? 'Loading…' : 'Load older entries' }}</button></div>
        </article>
    </section>
</template>
