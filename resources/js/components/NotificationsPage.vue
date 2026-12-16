<script setup>
import axios from 'axios';
import { inject, onMounted, ref, watch } from 'vue';
import { computed } from 'vue';
import ModuleDataCharts from './ModuleDataCharts.vue';

const props = defineProps({ businessId: { type: [Number, String], required: true } });
const businessTimezone = inject('businessTimezone', 'UTC');
const dateFilter = inject('dateFilter', ref('day'));
const emit = defineEmits(['unread-count', 'open-reconciliation']);
const notifications = ref([]);
const unreadCount = ref(0);
const filteredUnreadCount = ref(0);
const loading = ref(false);
const errorMessage = ref('');
const time = value => value ? new Intl.DateTimeFormat('en-KE', { dateStyle: 'medium', timeStyle: 'short', timeZone: businessTimezone.value }).format(new Date(value)) : '';
const notificationEventChart = computed(() => [...new Set(notifications.value.map(item => item.event || item.title))].map(event => ({ label: event, value: notifications.value.filter(item => (item.event || item.title) === event).length })).sort((a, b) => b.value - a.value));
const notificationReadChart = computed(() => [{ label: 'Unread', value: notifications.value.filter(item => !item.read_at).length }, { label: 'Read', value: notifications.value.filter(item => item.read_at).length }].filter(item => item.value));

async function loadNotifications() {
    loading.value = true;
    errorMessage.value = '';
    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/notifications`, { params: { range: dateFilter.value } });
        notifications.value = response.data.data;
        unreadCount.value = response.data.meta.unread_count;
        filteredUnreadCount.value = response.data.meta.filtered_unread_count;
        emit('unread-count', unreadCount.value);
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not load notifications.';
    } finally {
        loading.value = false;
    }
}

async function markRead(notification) {
    if (!notification.read_at) {
        try {
            await axios.post(`/api/businesses/${encodeURIComponent(props.businessId)}/notifications/${encodeURIComponent(notification.id)}/read`);
            notification.read_at = new Date().toISOString();
            unreadCount.value = Math.max(0, unreadCount.value - 1);
            emit('unread-count', unreadCount.value);
        } catch (error) {
            errorMessage.value = error.response?.data?.message || 'Could not update this notification.';
            return;
        }
    }
    if (['payment.unmatched', 'payment.review'].includes(notification.event)) emit('open-reconciliation');
}

async function markAllRead() {
    try {
        const response = await axios.post(`/api/businesses/${encodeURIComponent(props.businessId)}/notifications/read-all`, null, { params: { range: dateFilter.value } });
        notifications.value.forEach(notification => { notification.read_at ||= new Date().toISOString(); });
        unreadCount.value = response.data.data.unread_count;
        filteredUnreadCount.value = 0;
        emit('unread-count', 0);
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not mark notifications as read.';
    }
}

onMounted(loadNotifications);
watch(dateFilter, loadNotifications);
</script>

<template>
    <section class="module-page notifications-page">
        <header class="module-header"><div><div class="eyebrow">BUSINESS UPDATES</div><h1>Notifications</h1><p>Important alerts for the selected {{ dateFilter }} period.</p></div><button v-if="filteredUnreadCount" class="refresh-button" @click="markAllRead">Mark visible as read</button></header>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadNotifications">Retry</button></div>
        <ModuleDataCharts title="Notifications by event" description="Latest alerts currently loaded" :bars="notificationEventChart" :slices="notificationReadChart" />
        <article class="panel notification-list-panel">
            <div v-if="loading && !notifications.length" class="channel-list-state">Loading notifications…</div>
            <div v-else-if="!notifications.length" class="channel-list-state">You’re all caught up. New payment alerts will appear here.</div>
            <div v-else class="notification-list"><article v-for="notification in notifications" :key="notification.id" :class="['notification-row', { unread: !notification.read_at }]">
                <span class="notification-dot"></span><div class="notification-content"><header><strong>{{ notification.title }}</strong><time>{{ time(notification.created_at) }}</time></header><p>{{ notification.message }}</p><button class="inline-link" @click="markRead(notification)">{{ ['payment.unmatched', 'payment.review'].includes(notification.event) ? 'Review reconciliation' : notification.read_at ? 'Read' : 'Mark as read' }}</button></div>
            </article></div>
            <footer v-if="notifications.length" class="notification-list-footer">Showing latest {{ notifications.length }} notifications</footer>
        </article>
    </section>
</template>
