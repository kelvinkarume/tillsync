<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    description: { type: String, default: 'Current records' },
    bars: { type: Array, default: () => [] },
    slices: { type: Array, default: () => [] },
    currency: { type: String, default: undefined },
    format: { type: String, default: 'count' },
});
const colors = ['#17856b', '#8d82c8', '#e0a64d', '#4d93b8', '#d27665', '#80a66a', '#bd76a1', '#82928b'];
const maximum = computed(() => Math.max(1, ...props.bars.map(item => Number(item.value) || 0)));
const total = computed(() => props.slices.reduce((sum, item) => sum + (Number(item.value) || 0), 0));
const pie = computed(() => {
    if (!total.value) return 'conic-gradient(#e9efec 0 100%)';
    let cursor = 0;
    return `conic-gradient(${props.slices.map((item, index) => {
        const start = cursor;
        cursor += Number(item.value) / total.value * 100;
        return `${colors[index % colors.length]} ${start}% ${cursor}%`;
    }).join(', ')})`;
});
const amount = value => props.format === 'money'
    ? new Intl.NumberFormat('en-KE', { style: 'currency', currency: props.currency, maximumFractionDigits: 0 }).format(Number(value || 0))
    : new Intl.NumberFormat('en-KE', { maximumFractionDigits: 0 }).format(Number(value || 0));
</script>

<template>
    <section class="module-data-charts" :aria-label="title">
        <article class="panel module-chart-card">
            <div class="panel-heading"><div><h2>{{ title }}</h2><p>{{ description }}</p></div></div>
            <div v-if="bars.length" class="module-bar-chart" role="img" :aria-label="`${title} bar chart`">
                <div v-for="item in bars" :key="item.label" class="module-bar-row" :title="`${item.label}: ${amount(item.value)}`">
                    <span>{{ item.label }}</span><div class="module-bar-track"><i :style="{ width: `${Math.max(0, Number(item.value) / maximum * 100)}%` }"></i></div><strong>{{ amount(item.value) }}</strong>
                </div>
            </div>
            <div v-else class="module-chart-empty">No chart data available yet.</div>
        </article>
        <article class="panel module-chart-card module-chart-pie-card">
            <div class="panel-heading"><div><h2>Breakdown</h2><p>{{ format === 'money' ? 'Share of recorded amounts' : 'Share of recorded items' }}</p></div></div>
            <div class="module-pie-layout">
                <div class="module-pie" :style="{ background: pie }" role="img" :aria-label="`Breakdown pie chart, total ${amount(total)}`"></div>
                <div v-if="slices.length" class="module-pie-legend"><div v-for="(item, index) in slices" :key="item.label" class="module-pie-item"><i :style="{ background: colors[index % colors.length] }"></i><span>{{ item.label }}</span><strong>{{ amount(item.value) }}</strong></div></div>
                <div v-else class="module-chart-empty">No chart data available yet.</div>
            </div>
            <div class="module-pie-total"><span>Total</span><strong>{{ amount(total) }}</strong></div>
        </article>
    </section>
</template>
