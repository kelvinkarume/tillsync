<script setup>
import axios from 'axios';
import { ref } from 'vue';

const props = defineProps({ businessId: { type: [Number, String], required: true }, resource: { type: String, required: true }, recordId: { type: [Number, String], required: true }, recordLabel: { type: String, required: true } });
const emit = defineEmits(['cancel', 'completed']);
const reason = ref('');
const saving = ref(false);
const errorMessage = ref('');

async function submitCorrection() {
    saving.value = true;
    errorMessage.value = '';
    try {
        await axios.post(`/api/businesses/${encodeURIComponent(props.businessId)}/${props.resource}/${props.recordId}/void`, { reason: reason.value.trim() });
        emit('completed');
    } catch (error) {
        errorMessage.value = error.response?.data?.errors
            ? Object.values(error.response.data.errors).flat().join(' ')
            : error.response?.data?.message || 'Could not record this correction.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <section class="panel correction-form-panel" role="region" aria-label="Void financial record">
        <div class="panel-heading"><div><h2>Void {{ recordLabel }}</h2><p>The original record stays in history; totals will exclude it.</p></div><button class="refresh-button" type="button" @click="emit('cancel')">Cancel</button></div>
        <form class="correction-form" @submit.prevent="submitCorrection"><label>Reason for correction<textarea v-model="reason" minlength="5" maxlength="1000" required placeholder="Explain why this record is incorrect"></textarea></label><div v-if="errorMessage" class="dashboard-error" role="alert">{{ errorMessage }}</div><button class="correction-submit" type="submit" :disabled="saving">{{ saving ? 'Saving…' : 'Confirm void' }}</button></form>
    </section>
</template>
