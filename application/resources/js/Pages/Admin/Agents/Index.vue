<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    agents: Object,
    statusFilter: String,
    statuses: Array,
    countries: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const activeAgent = ref(null);
const reviewModalOpen = ref(null); // 'approve' | 'correction' | 'reject'
const territoryAgent = ref(null);
const geo = ref({ states: [], lgas: [], localities: [], districts: [] });
const geoCache = new Map();

const territoryForm = useForm({
    country_id: '',
    state_id: '',
    lga_id: '',
    locality_id: '',
    district_id: '',
    is_primary: false,
});

const fetchGeo = async (routeName, params = {}) => {
    const url = route(routeName, params);
    if (geoCache.has(url)) return geoCache.get(url);
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    const json = res.ok ? await res.json() : { data: [] };
    const rows = json.data || [];
    geoCache.set(url, rows);
    return rows;
};

const openTerritoryModal = (agent) => {
    territoryAgent.value = agent;
    territoryForm.reset();
    territoryForm.clearErrors();
    geo.value = { states: [], lgas: [], localities: [], districts: [] };
};

const onGeoCountryChange = async () => {
    territoryForm.state_id = '';
    territoryForm.lga_id = '';
    territoryForm.locality_id = '';
    territoryForm.district_id = '';
    geo.value = { states: [], lgas: [], localities: [], districts: [] };
    if (territoryForm.country_id) {
        geo.value.states = await fetchGeo('geography.states', { country_id: territoryForm.country_id });
    }
};

const onGeoStateChange = async () => {
    territoryForm.lga_id = '';
    territoryForm.locality_id = '';
    territoryForm.district_id = '';
    geo.value.lgas = [];
    geo.value.localities = [];
    geo.value.districts = [];
    if (territoryForm.state_id) {
        [geo.value.lgas, geo.value.localities] = await Promise.all([
            fetchGeo('geography.lgas', { state_id: territoryForm.state_id }),
            fetchGeo('geography.localities', { state_id: territoryForm.state_id }),
        ]);
    }
};

const onGeoLgaChange = async () => {
    territoryForm.locality_id = '';
    territoryForm.district_id = '';
    geo.value.districts = [];
    if (territoryForm.state_id) {
        geo.value.localities = await fetchGeo('geography.localities', {
            state_id: territoryForm.state_id,
            ...(territoryForm.lga_id ? { lga_id: territoryForm.lga_id } : {}),
        });
    }
};

const onGeoLocalityChange = async () => {
    territoryForm.district_id = '';
    geo.value.districts = [];
    if (territoryForm.locality_id) {
        geo.value.districts = await fetchGeo('geography.districts', { locality_id: territoryForm.locality_id });
    }
};

const submitTerritory = () => {
    if (!territoryAgent.value) return;
    territoryForm.post(route('admin.agents.territories.store', territoryAgent.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            territoryAgent.value = null;
        },
    });
};

const setPrimaryTerritory = (agent, territory) => {
    router.patch(route('admin.agents.territories.primary', [agent.id, territory.id]), {}, { preserveScroll: true });
};

const toggleTerritoryStatus = (agent, territory) => {
    const routeName = territory.status === 'active'
        ? 'admin.agents.territories.suspend'
        : 'admin.agents.territories.activate';
    router.patch(route(routeName, [agent.id, territory.id]), {}, { preserveScroll: true });
};

const form = useForm({
    agent_status: '',
    feedback: '',
});

const openReviewModal = (agent, action) => {
    activeAgent.value = agent;
    reviewModalOpen.value = action;
    form.reset();

    if (action === 'approve') {
        form.agent_status = 'approved';
    } else if (action === 'correction') {
        form.agent_status = 'correction_required';
    } else if (action === 'reject') {
        form.agent_status = 'rejected';
    }
};

const closeReviewModal = () => {
    reviewModalOpen.value = null;
    activeAgent.value = null;
    form.reset();
};

const submitReview = () => {
    if (!activeAgent.value) return;

    form.patch(route('admin.agents.update', activeAgent.value.id), {
        preserveScroll: true,
        onSuccess: () => closeReviewModal(),
    });
};

const filterByStatus = (statusValue) => {
    router.get(route('admin.agents.index'), { status: statusValue }, { preserveState: true });
};
</script>

<template>
    <Head title="Agent Applications Management — PropertyPro Admin" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    Affiliate Agent Applications
                </h2>
                <span class="text-sm text-gray-500">Compliance & Onboarding</span>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <!-- Flash Message -->
                <div v-if="page.props.flash?.success" class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-lg text-sm">
                    {{ page.props.flash.success }}
                </div>

                <!-- Status Tabs -->
                <div class="flex space-x-2 border-b border-gray-200 pb-2">
                    <button
                        v-for="status in props.statuses"
                        :key="status.value"
                        @click="filterByStatus(status.value)"
                        class="px-4 py-2 rounded-lg text-sm font-medium transition"
                        :class="props.statusFilter === status.value ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white text-gray-700 hover:bg-gray-100'"
                    >
                        {{ status.label }}
                    </button>
                </div>

                <!-- Agents Table -->
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-gray-900">
                        <div v-if="props.agents.data.length === 0" class="text-center py-12 text-gray-500">
                            No agent applications found for status: <span class="font-semibold text-gray-700">{{ props.statusFilter }}</span>.
                        </div>

                        <div v-else class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead>
                                    <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wider bg-gray-50">
                                        <th class="px-4 py-3">Applicant</th>
                                        <th class="px-4 py-3">Contact</th>
                                        <th class="px-4 py-3">Agency Credentials</th>
                                        <th class="px-4 py-3">Status</th>
                                        <th class="px-4 py-3">Submitted</th>
                                        <th class="px-4 py-3 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 text-sm">
                                    <tr v-for="agent in props.agents.data" :key="agent.id" class="hover:bg-gray-50 transition">
                                        <td class="px-4 py-4 whitespace-nowrap font-medium text-gray-900">
                                            {{ agent.name }}
                                        </td>
                                        <td class="px-4 py-4 whitespace-nowrap text-gray-600">
                                            <div>{{ agent.email }}</div>
                                            <div class="text-xs text-gray-400">{{ agent.phone || 'No phone' }}</div>
                                        </td>
                                        <td class="px-4 py-4 text-gray-600">
                                            <div class="font-medium text-gray-800">{{ agent.agency_name || 'Individual' }}</div>
                                            <div class="text-xs text-gray-500">{{ agent.city }}, {{ agent.country }}</div>
                                            <div v-if="agent.license_number" class="text-xs text-indigo-600 font-mono">Lic: {{ agent.license_number }}</div>
                                            <div v-if="agent.bank_name" class="text-[11px] text-slate-500 mt-0.5">
                                                {{ agent.bank_name }} (*{{ agent.account_number_last4 || '----' }}) &bull;
                                                <span class="font-semibold">{{ agent.bank_verification_status }}</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-4 whitespace-nowrap">
                                            <span
                                                class="px-2.5 py-0.5 rounded-full text-xs font-semibold"
                                                :class="{
                                                    'bg-amber-100 text-amber-800': agent.agent_status === 'pending_review',
                                                    'bg-blue-100 text-blue-800': agent.agent_status === 'correction_required',
                                                    'bg-emerald-100 text-emerald-800': agent.agent_status === 'approved',
                                                    'bg-red-100 text-red-800': agent.agent_status === 'rejected',
                                                }"
                                            >
                                                {{ agent.agent_status }}
                                            </span>
                                            <div v-if="agent.reviewer_name" class="text-xs text-gray-400 mt-0.5">By: {{ agent.reviewer_name }}</div>
                                        </td>
                                        <td class="px-4 py-4 whitespace-nowrap text-gray-500 text-xs">
                                            {{ agent.submitted_at || 'N/A' }}
                                        </td>
                                        <td class="px-4 py-4 whitespace-nowrap text-right space-x-2">
                                            <button
                                                type="button"
                                                @click="openTerritoryModal(agent)"
                                                class="text-xs px-2.5 py-1.5 bg-blue-600 text-white rounded hover:bg-blue-500 font-medium"
                                            >
                                                Territories ({{ agent.territories?.length || 0 }})
                                            </button>
                                            <button
                                                v-if="agent.agent_status !== 'approved'"
                                                @click="openReviewModal(agent, 'approve')"
                                                class="text-xs px-2.5 py-1.5 bg-emerald-600 text-white rounded hover:bg-emerald-500 font-medium"
                                            >
                                                Approve
                                            </button>
                                            <button
                                                v-if="agent.agent_status !== 'approved' && agent.agent_status !== 'correction_required'"
                                                @click="openReviewModal(agent, 'correction')"
                                                class="text-xs px-2.5 py-1.5 bg-amber-600 text-white rounded hover:bg-amber-500 font-medium"
                                            >
                                                Correction
                                            </button>
                                            <button
                                                v-if="agent.agent_status !== 'rejected'"
                                                @click="openReviewModal(agent, 'reject')"
                                                class="text-xs px-2.5 py-1.5 bg-red-600 text-white rounded hover:bg-red-500 font-medium"
                                            >
                                                Reject
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Review Action Modal -->
        <Modal :show="reviewModalOpen !== null" @close="closeReviewModal">
            <div class="p-6">
                <h3 class="text-lg font-bold text-gray-900 mb-2">
                    <span v-if="reviewModalOpen === 'approve'">Approve Agent Application</span>
                    <span v-else-if="reviewModalOpen === 'correction'">Request Application Corrections</span>
                    <span v-else>Reject Agent Application</span>
                </h3>

                <p class="text-sm text-gray-600 mb-4">
                    Applicant: <strong class="text-gray-900">{{ activeAgent?.name }}</strong> ({{ activeAgent?.email }})
                </p>

                <form @submit.prevent="submitReview" class="space-y-4">
                    <div v-if="reviewModalOpen === 'approve'">
                        <p class="text-sm text-gray-700">
                            Approving will activate this agent's affiliate status, unlock their agent dashboard, and allow them to generate referral marketing links.
                        </p>
                    </div>

                    <div v-else>
                        <InputLabel
                            for="feedback"
                            :value="reviewModalOpen === 'correction' ? 'Correction Requirements *' : 'Rejection Reason *'"
                        />
                        <textarea
                            id="feedback"
                            rows="4"
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm"
                            v-model="form.feedback"
                            :placeholder="reviewModalOpen === 'correction' ? 'Specify missing or illegible details for the agent to update...' : 'Explain why this application was declined...'"
                            required
                        ></textarea>
                        <InputError class="mt-2" :message="form.errors.feedback" />
                    </div>

                    <div class="flex justify-end space-x-3 pt-4 border-t border-gray-100">
                        <SecondaryButton @click="closeReviewModal">Cancel</SecondaryButton>
                        <PrimaryButton
                            v-if="reviewModalOpen === 'approve'"
                            class="bg-emerald-600 hover:bg-emerald-500"
                            :disabled="form.processing"
                        >
                            Confirm Approval
                        </PrimaryButton>
                        <PrimaryButton
                            v-else-if="reviewModalOpen === 'correction'"
                            class="bg-amber-600 hover:bg-amber-500"
                            :disabled="form.processing"
                        >
                            Send Correction Request
                        </PrimaryButton>
                        <DangerButton
                            v-else
                            :disabled="form.processing"
                        >
                            Confirm Rejection
                        </DangerButton>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- Territory Assignment Modal -->
        <Modal :show="Boolean(territoryAgent)" @close="territoryAgent = null">
            <div v-if="territoryAgent" class="p-6 space-y-4 text-xs">
                <h3 class="text-base font-bold text-gray-900">Territories — {{ territoryAgent.name }}</h3>
                <div v-if="territoryAgent.territories?.length" class="space-y-2">
                    <div v-for="t in territoryAgent.territories" :key="t.id" class="flex items-center justify-between p-2.5 bg-gray-50 rounded-lg border border-gray-200">
                        <div>
                            <span class="font-semibold text-gray-900">{{ t.label }}</span>
                            <span v-if="t.is_primary" class="ml-2 px-1.5 py-0.5 bg-blue-100 text-blue-700 rounded text-[10px] font-bold">PRIMARY</span>
                            <span class="ml-1 text-[10px] uppercase text-gray-500">[{{ t.status }}]</span>
                        </div>
                        <div class="space-x-2">
                            <button v-if="!t.is_primary" type="button" @click="setPrimaryTerritory(territoryAgent, t)" class="text-blue-600 font-bold hover:underline">Set Primary</button>
                            <button type="button" @click="toggleTerritoryStatus(territoryAgent, t)" class="text-amber-600 font-bold hover:underline">
                                {{ t.status === 'active' ? 'Suspend' : 'Activate' }}
                            </button>
                        </div>
                    </div>
                </div>
                <form @submit.prevent="submitTerritory" class="space-y-3 pt-3 border-t border-gray-100">
                    <div v-if="territoryForm.errors.geography" class="p-2.5 bg-rose-50 text-rose-800 rounded-lg font-semibold">
                        {{ territoryForm.errors.geography }}
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <select v-model="territoryForm.country_id" @change="onGeoCountryChange" class="text-xs rounded-lg border-gray-200">
                            <option value="">Select Country</option>
                            <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                        <select v-model="territoryForm.state_id" @change="onGeoStateChange" :disabled="!territoryForm.country_id" class="text-xs rounded-lg border-gray-200 disabled:bg-gray-100">
                            <option value="">Optional State</option>
                            <option v-for="s in geo.states" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                        <select v-model="territoryForm.lga_id" @change="onGeoLgaChange" :disabled="!territoryForm.state_id" class="text-xs rounded-lg border-gray-200 disabled:bg-gray-100">
                            <option value="">Optional LGA</option>
                            <option v-for="l in geo.lgas" :key="l.id" :value="l.id">{{ l.name }}</option>
                        </select>
                        <select v-model="territoryForm.locality_id" @change="onGeoLocalityChange" :disabled="!territoryForm.state_id" class="text-xs rounded-lg border-gray-200 disabled:bg-gray-100">
                            <option value="">Optional Locality</option>
                            <option v-for="loc in geo.localities" :key="loc.id" :value="loc.id">{{ loc.name }}</option>
                        </select>
                        <select v-model="territoryForm.district_id" :disabled="!territoryForm.locality_id" class="text-xs rounded-lg border-gray-200 disabled:bg-gray-100">
                            <option value="">Optional District</option>
                            <option v-for="d in geo.districts" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                        <label class="inline-flex items-center gap-2 font-semibold text-gray-700">
                            <input v-model="territoryForm.is_primary" type="checkbox" class="rounded border-gray-300 text-blue-600" />
                            Primary Territory
                        </label>
                    </div>
                    <div class="flex justify-end gap-2">
                        <SecondaryButton type="button" @click="territoryAgent = null">Close</SecondaryButton>
                        <PrimaryButton :disabled="territoryForm.processing">Assign Territory</PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
