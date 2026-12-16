<script setup>
import axios from 'axios';
import { inject, onMounted, ref, watch } from 'vue';
import { computed } from 'vue';
import ModuleDataCharts from './ModuleDataCharts.vue';

const props = defineProps({ businessId: { type: [Number, String], required: true }, userRole: { type: String, required: true } });
const businessTimezone = inject('businessTimezone', 'UTC');
const dateFilter = inject('dateFilter', ref('day'));
const members = ref([]);
const invitations = ref([]);
const email = ref('');
const role = ref('cashier');
const inviteUrl = ref('');
const loading = ref(false);
const saving = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const canManage = ['owner', 'manager'].includes(props.userRole);
const roleNames = { owner: 'Owner', manager: 'Manager', accountant: 'Accountant', cashier: 'Cashier' };
const teamRoleChart = computed(() => ['owner', 'manager', 'accountant', 'cashier'].map(role => ({ label: roleNames[role], value: members.value.filter(member => member.role === role).length })).filter(item => item.value));
const invitationChart = computed(() => [{ label: 'Accepted members', value: members.value.length }, { label: 'Pending invitations', value: invitations.value.length }].filter(item => item.value));

async function loadMembers() {
    loading.value = true;
    errorMessage.value = '';
    try {
        const [memberResponse, inviteResponse] = await Promise.all([
            axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/team-members`, { params: { range: dateFilter.value } }),
            canManage ? axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/team-invitations`, { params: { range: dateFilter.value } }) : Promise.resolve({ data: { data: [] } }),
        ]);
        members.value = memberResponse.data.data;
        invitations.value = inviteResponse.data.data;
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not load team members.';
    } finally {
        loading.value = false;
    }
}

async function addMember() {
    saving.value = true;
    errorMessage.value = '';
    successMessage.value = '';
    try {
        const response = await axios.post(`/api/businesses/${encodeURIComponent(props.businessId)}/team-invitations`, { email: email.value.trim(), role: role.value });
        invitations.value.unshift(response.data.data);
        inviteUrl.value = response.data.data.invite_url;
        email.value = '';
        successMessage.value = response.data.data.email_sent ? 'Invitation emailed. The person joins after accepting the link.' : 'Configure outbound email or copy the secure link below to share the invitation.';
    } catch (error) {
        errorMessage.value = error.response?.data?.errors
            ? Object.values(error.response.data.errors).flat().join(' ')
            : error.response?.data?.message || 'Could not add this team member.';
    } finally {
        saving.value = false;
    }
}

async function revokeInvitation(invitation) {
    errorMessage.value = '';
    try {
        await axios.delete(`/api/businesses/${encodeURIComponent(props.businessId)}/team-invitations/${invitation.id}`);
        invitations.value = invitations.value.filter(item => item.id !== invitation.id);
        if (inviteUrl.value && inviteUrl.value.includes('/invitations/')) inviteUrl.value = '';
        successMessage.value = 'Invitation revoked.';
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not revoke this invitation.';
    }
}

async function copyInviteLink() {
    try {
        await navigator.clipboard.writeText(inviteUrl.value);
        successMessage.value = 'Invitation link copied.';
    } catch {
        successMessage.value = 'Copy the invitation link from the field.';
    }
}

const expiration = value => new Intl.DateTimeFormat('en-KE', { dateStyle: 'medium', timeZone: businessTimezone.value }).format(new Date(value));

async function changeRole(member, nextRole) {
    if (!nextRole || nextRole === member.role) return;
    const previousRole = member.role;
    member.role = nextRole;
    errorMessage.value = '';
    try {
        await axios.patch(`/api/businesses/${encodeURIComponent(props.businessId)}/team-members/${member.id}`, { role: nextRole });
        successMessage.value = `${member.name}'s role updated.`;
    } catch (error) {
        member.role = previousRole;
        errorMessage.value = error.response?.data?.message || 'Could not update this role.';
    }
}

async function removeMember(member) {
    errorMessage.value = '';
    try {
        await axios.delete(`/api/businesses/${encodeURIComponent(props.businessId)}/team-members/${member.id}`);
        members.value = members.value.filter(item => item.id !== member.id);
        successMessage.value = `${member.name} removed from this business.`;
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not remove this team member.';
    }
}

onMounted(loadMembers);
watch(dateFilter, loadMembers);
</script>

<template>
    <section class="module-page team-page">
        <header class="module-header"><div><div class="eyebrow">BUSINESS ACCESS</div><h1>Team members</h1><p>Manage who can access this business and what their role allows.</p></div><span class="module-count">{{ members.length }} members</span></header>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadMembers">Retry</button></div>
        <div v-if="successMessage" class="channel-success" role="status">{{ successMessage }}</div>
        <ModuleDataCharts title="Team access by role" description="Active business members and pending invitations" :bars="teamRoleChart" :slices="invitationChart" />
        <section class="team-layout">
            <article v-if="canManage" class="panel team-add-panel"><div class="panel-heading"><div><h2>Invite a team member</h2><p>We’ll email them a secure, single use link.</p></div></div>
                <form class="team-add-form" @submit.prevent="addMember"><label>Email address<input v-model="email" type="email" maxlength="255" placeholder="person@example.com" required></label><label>Role<select v-model="role" required><option value="cashier">Cashier</option><option value="accountant">Accountant</option><option v-if="userRole === 'owner'" value="manager">Manager</option></select></label><button class="submit-button" :disabled="saving">{{ saving ? 'Sending…' : 'Send invitation' }}</button></form>
                <p class="channel-form-note">Invitations expire after seven days. Managers can invite accountants and cashiers; only owners can invite managers.</p>
                <div v-if="inviteUrl" class="invite-link-box"><label>Invite link<input readonly :value="inviteUrl"></label><button class="refresh-button" @click="copyInviteLink">Copy link</button></div>
            </article>
            <article class="panel team-list-panel"><div class="panel-heading"><div><h2>Business access</h2><p>Role changes apply to this business only.</p></div></div>
                <div v-if="loading" class="channel-list-state">Loading team…</div>
                <div v-else class="team-member-list"><div v-for="member in members" :key="member.id" class="team-member-row"><span class="avatar team-avatar">{{ member.name.split(/\s+/).map(part => part[0]).slice(0, 2).join('').toUpperCase() }}</span><div class="team-member-info"><strong>{{ member.name }}</strong><small>{{ member.email }}</small></div>
                    <span v-if="!canManage || member.role === 'owner'" class="team-role-label">{{ roleNames[member.role] }}</span>
                    <select v-else :value="member.role" class="team-role-select" :aria-label="`Role for ${member.name}`" @change="changeRole(member, $event.target.value)"><option value="cashier">Cashier</option><option value="accountant">Accountant</option><option v-if="userRole === 'owner' || member.role === 'manager'" value="manager">Manager</option></select>
                    <button v-if="canManage && member.role !== 'owner'" class="team-remove-button" @click="removeMember(member)">Remove</button>
                </div><div v-if="!members.length" class="channel-list-state">No team members yet.</div></div>
                <section v-if="canManage && invitations.length" class="pending-invitations"><h3>Pending invitations <span>{{ invitations.length }}</span></h3><div v-for="invitation in invitations" :key="invitation.id" class="pending-invitation-row"><span><strong>{{ invitation.email }}</strong><small>{{ roleNames[invitation.role] }} · Expires {{ expiration(invitation.expires_at) }}</small></span><button class="team-remove-button" @click="revokeInvitation(invitation)">Revoke</button></div></section>
            </article>
        </section>
        <div class="panel team-permissions-panel"><div class="panel-heading"><div><h2>Role permissions</h2><p>Access rules currently enforced by the API</p></div></div><div class="team-permission-list"><p><strong>Owner</strong><span>Full access, including staff and payment channel management.</span></p><p><strong>Manager</strong><span>Manage staff, channels, and day to day business activity; cannot assign manager access.</span></p><p><strong>Accountant</strong><span>View business data, reconcile payments, and record daily closings.</span></p><p><strong>Cashier</strong><span>View business data and record sales, payments, and expenses.</span></p></div></div>
    </section>
</template>
