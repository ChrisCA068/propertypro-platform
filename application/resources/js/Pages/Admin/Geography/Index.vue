<script setup>
import FlashBanner from '@/Components/FlashBanner.vue';
import InputError from '@/Components/InputError.vue';
import Modal from '@/Components/Modal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Globe, MapPin, Pencil, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    countries: { type: Array, default: () => [] },
    states: { type: Array, default: () => [] },
    lgas: { type: Array, default: () => [] },
    localities: { type: Array, default: () => [] },
    districts: { type: Array, default: () => [] },
});

const activeTab = ref('countries');
const editingItem = ref(null);

const countryForm = useForm({ name: '', iso_code: '' });
const stateForm = useForm({ country_id: '', name: '', code: '', is_federal_capital: false });
const lgaForm = useForm({ state_id: '', name: '', code: '' });
const localityForm = useForm({ state_id: '', name: '', code: '', lga_ids: [] });
const districtForm = useForm({ locality_id: '', name: '', code: '' });

const editForm = useForm({
    entity: '',
    id: null,
    country_id: '',
    state_id: '',
    locality_id: '',
    name: '',
    code: '',
    iso_code: '',
    is_federal_capital: false,
    lga_ids: [],
});

const lgasForLocalityState = computed(() => {
    if (!localityForm.state_id) return [];
    return props.lgas.filter((l) => String(l.state_id) === String(localityForm.state_id));
});

const lgasForEditLocalityState = computed(() => {
    if (!editForm.state_id) return [];
    return props.lgas.filter((l) => String(l.state_id) === String(editForm.state_id));
});

watch(() => localityForm.state_id, () => {
    localityForm.lga_ids = [];
});

const submitCreate = (entity) => {
    const map = {
        countries: [countryForm, 'admin.geography.countries.store'],
        states: [stateForm, 'admin.geography.states.store'],
        lgas: [lgaForm, 'admin.geography.lgas.store'],
        localities: [localityForm, 'admin.geography.localities.store'],
        districts: [districtForm, 'admin.geography.districts.store'],
    };
    const [form, routeName] = map[entity];
    form.post(route(routeName), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
};

const openEdit = (entity, row) => {
    editingItem.value = { entity, row };
    editForm.clearErrors();
    editForm.entity = entity;
    editForm.id = row.id;
    editForm.name = row.name || '';
    editForm.code = row.code || '';
    editForm.iso_code = row.iso_code || '';
    editForm.country_id = row.country_id || '';
    editForm.state_id = row.state_id || '';
    editForm.locality_id = row.locality_id || '';
    editForm.is_federal_capital = Boolean(row.is_federal_capital);
    editForm.lga_ids = Array.isArray(row.lga_ids) ? [...row.lga_ids] : [];
};

const submitEdit = () => {
    if (!editingItem.value) return;
    const routeMap = {
        countries: 'admin.geography.countries.update',
        states: 'admin.geography.states.update',
        lgas: 'admin.geography.lgas.update',
        localities: 'admin.geography.localities.update',
        districts: 'admin.geography.districts.update',
    };
    editForm.put(route(routeMap[editForm.entity], editForm.id), {
        preserveScroll: true,
        onSuccess: () => {
            editingItem.value = null;
        },
    });
};

const destroyRow = (entity, row) => {
    if (!confirm(`Delete ${row.name}?`)) return;
    const routeMap = {
        countries: 'admin.geography.countries.destroy',
        states: 'admin.geography.states.destroy',
        lgas: 'admin.geography.lgas.destroy',
        localities: 'admin.geography.localities.destroy',
        districts: 'admin.geography.districts.destroy',
    };
    router.delete(route(routeMap[entity], row.id), { preserveScroll: true });
};
</script>

<template>
    <Head title="Geography Hierarchy Management" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold text-xl text-slate-900 leading-tight flex items-center gap-2">
                        <Globe class="h-5 w-5 text-blue-600" />
                        Geography Hierarchy Management
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">Manage countries, states, LGAs, multi-LGA localities, and districts.</p>
                </div>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <FlashBanner />

            <div v-if="$page.props.errors?.geography" class="p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs font-semibold">
                {{ $page.props.errors.geography }}
            </div>

            <!-- Tabs -->
            <div class="flex flex-wrap gap-2 bg-white p-2 rounded-2xl border border-slate-200/80 shadow-sm text-xs font-bold">
                <button
                    v-for="tab in [
                        { id: 'countries', label: `Countries (${countries.length})` },
                        { id: 'states', label: `States (${states.length})` },
                        { id: 'lgas', label: `LGAs (${lgas.length})` },
                        { id: 'localities', label: `Localities (${localities.length})` },
                        { id: 'districts', label: `Districts (${districts.length})` },
                    ]"
                    :key="tab.id"
                    type="button"
                    @click="activeTab = tab.id"
                    :class="[
                        'px-4 py-2 rounded-xl transition',
                        activeTab === tab.id ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100',
                    ]"
                >
                    {{ tab.label }}
                </button>
            </div>

            <!-- Countries -->
            <div v-if="activeTab === 'countries'" class="space-y-4">
                <form @submit.prevent="submitCreate('countries')" class="bg-white p-5 rounded-2xl border border-slate-200/80 grid grid-cols-1 sm:grid-cols-3 gap-3 items-end text-xs">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Country Name *</label>
                        <input v-model="countryForm.name" type="text" required class="w-full text-xs rounded-xl border-slate-200" />
                        <InputError :message="countryForm.errors.name" class="mt-1" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">ISO Code *</label>
                        <input v-model="countryForm.iso_code" type="text" required placeholder="NG" class="w-full text-xs rounded-xl border-slate-200 uppercase font-mono" />
                        <InputError :message="countryForm.errors.iso_code" class="mt-1" />
                    </div>
                    <button type="submit" :disabled="countryForm.processing" class="py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold">Add Country</button>
                </form>

                <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Name</th>
                                <th class="px-4 py-3">ISO</th>
                                <th class="px-4 py-3">States</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="c in countries" :key="c.id">
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ c.name }}</td>
                                <td class="px-4 py-3 font-mono">{{ c.iso_code }}</td>
                                <td class="px-4 py-3">{{ c.states_count }}</td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button type="button" @click="openEdit('countries', c)" class="text-blue-600 font-bold hover:underline inline-flex items-center gap-1"><Pencil class="h-3 w-3" /> Edit</button>
                                    <button type="button" @click="destroyRow('countries', c)" class="text-rose-600 font-bold hover:underline inline-flex items-center gap-1"><Trash2 class="h-3 w-3" /> Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- States -->
            <div v-if="activeTab === 'states'" class="space-y-4">
                <form @submit.prevent="submitCreate('states')" class="bg-white p-5 rounded-2xl border border-slate-200/80 grid grid-cols-1 sm:grid-cols-5 gap-3 items-end text-xs">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Country *</label>
                        <select v-model="stateForm.country_id" required class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">Select Country</option>
                            <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">State Name *</label>
                        <input v-model="stateForm.name" type="text" required class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Code</label>
                        <input v-model="stateForm.code" type="text" placeholder="LA" class="w-full text-xs rounded-xl border-slate-200 uppercase font-mono" />
                    </div>
                    <label class="inline-flex items-center gap-2 py-2.5 font-semibold text-slate-700">
                        <input v-model="stateForm.is_federal_capital" type="checkbox" class="rounded border-slate-300 text-blue-600" />
                        Federal Capital
                    </label>
                    <button type="submit" :disabled="stateForm.processing" class="py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold">Add State</button>
                </form>

                <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Name</th>
                                <th class="px-4 py-3">Country</th>
                                <th class="px-4 py-3">Code</th>
                                <th class="px-4 py-3">FCT</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="s in states" :key="s.id">
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ s.name }}</td>
                                <td class="px-4 py-3">{{ s.country?.name }}</td>
                                <td class="px-4 py-3 font-mono">{{ s.code || '—' }}</td>
                                <td class="px-4 py-3">{{ s.is_federal_capital ? 'Yes' : 'No' }}</td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button type="button" @click="openEdit('states', s)" class="text-blue-600 font-bold hover:underline">Edit</button>
                                    <button type="button" @click="destroyRow('states', s)" class="text-rose-600 font-bold hover:underline">Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- LGAs -->
            <div v-if="activeTab === 'lgas'" class="space-y-4">
                <form @submit.prevent="submitCreate('lgas')" class="bg-white p-5 rounded-2xl border border-slate-200/80 grid grid-cols-1 sm:grid-cols-4 gap-3 items-end text-xs">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">State *</label>
                        <select v-model="lgaForm.state_id" required class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">Select State</option>
                            <option v-for="s in states" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">LGA Name *</label>
                        <input v-model="lgaForm.name" type="text" required class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Code</label>
                        <input v-model="lgaForm.code" type="text" class="w-full text-xs rounded-xl border-slate-200 uppercase font-mono" />
                    </div>
                    <button type="submit" :disabled="lgaForm.processing" class="py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold">Add LGA</button>
                </form>

                <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Name</th>
                                <th class="px-4 py-3">State</th>
                                <th class="px-4 py-3">Code</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="l in lgas" :key="l.id">
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ l.name }}</td>
                                <td class="px-4 py-3">{{ l.state?.name }}</td>
                                <td class="px-4 py-3 font-mono">{{ l.code || '—' }}</td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button type="button" @click="openEdit('lgas', l)" class="text-blue-600 font-bold hover:underline">Edit</button>
                                    <button type="button" @click="destroyRow('lgas', l)" class="text-rose-600 font-bold hover:underline">Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Localities (Multi-LGA) -->
            <div v-if="activeTab === 'localities'" class="space-y-4">
                <form @submit.prevent="submitCreate('localities')" class="bg-white p-5 rounded-2xl border border-slate-200/80 space-y-3 text-xs">
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                        <div>
                            <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">State *</label>
                            <select v-model="localityForm.state_id" required class="w-full text-xs rounded-xl border-slate-200">
                                <option value="">Select State</option>
                                <option v-for="s in states" :key="s.id" :value="s.id">{{ s.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Locality Name *</label>
                            <input v-model="localityForm.name" type="text" required class="w-full text-xs rounded-xl border-slate-200" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Code</label>
                            <input v-model="localityForm.code" type="text" class="w-full text-xs rounded-xl border-slate-200 uppercase font-mono" />
                        </div>
                        <button type="submit" :disabled="localityForm.processing" class="py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold">Add Locality</button>
                    </div>
                    <div v-if="lgasForLocalityState.length" class="pt-2 border-t border-slate-100">
                        <div class="text-[10px] font-bold uppercase text-slate-500 mb-2">Assign LGAs (Multi-LGA Supported)</div>
                        <div class="flex flex-wrap gap-3">
                            <label v-for="l in lgasForLocalityState" :key="l.id" class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-700">
                                <input v-model="localityForm.lga_ids" :value="l.id" type="checkbox" class="rounded border-slate-300 text-blue-600" />
                                {{ l.name }}
                            </label>
                        </div>
                    </div>
                </form>

                <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Name</th>
                                <th class="px-4 py-3">State</th>
                                <th class="px-4 py-3">Linked LGAs</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="loc in localities" :key="loc.id">
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ loc.name }}</td>
                                <td class="px-4 py-3">{{ loc.state?.name }}</td>
                                <td class="px-4 py-3">{{ loc.lga_names?.length ? loc.lga_names.join(', ') : '—' }}</td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button type="button" @click="openEdit('localities', loc)" class="text-blue-600 font-bold hover:underline">Edit</button>
                                    <button type="button" @click="destroyRow('localities', loc)" class="text-rose-600 font-bold hover:underline">Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Districts -->
            <div v-if="activeTab === 'districts'" class="space-y-4">
                <form @submit.prevent="submitCreate('districts')" class="bg-white p-5 rounded-2xl border border-slate-200/80 grid grid-cols-1 sm:grid-cols-4 gap-3 items-end text-xs">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Locality *</label>
                        <select v-model="districtForm.locality_id" required class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">Select Locality</option>
                            <option v-for="loc in localities" :key="loc.id" :value="loc.id">{{ loc.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">District Name *</label>
                        <input v-model="districtForm.name" type="text" required class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Code</label>
                        <input v-model="districtForm.code" type="text" class="w-full text-xs rounded-xl border-slate-200 uppercase font-mono" />
                    </div>
                    <button type="submit" :disabled="districtForm.processing" class="py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold">Add District</button>
                </form>

                <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Name</th>
                                <th class="px-4 py-3">Locality</th>
                                <th class="px-4 py-3">Code</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="d in districts" :key="d.id">
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ d.name }}</td>
                                <td class="px-4 py-3">{{ d.locality?.name }}</td>
                                <td class="px-4 py-3 font-mono">{{ d.code || '—' }}</td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button type="button" @click="openEdit('districts', d)" class="text-blue-600 font-bold hover:underline">Edit</button>
                                    <button type="button" @click="destroyRow('districts', d)" class="text-rose-600 font-bold hover:underline">Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Edit Modal -->
        <Modal :show="Boolean(editingItem)" max-width="lg" @close="editingItem = null">
            <div v-if="editingItem" class="p-6 space-y-4 text-xs">
                <h3 class="text-base font-extrabold text-slate-900">Edit {{ editForm.name }}</h3>
                <form @submit.prevent="submitEdit" class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Name *</label>
                        <input v-model="editForm.name" type="text" required class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div v-if="editForm.entity === 'countries'">
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">ISO Code *</label>
                        <input v-model="editForm.iso_code" type="text" required class="w-full text-xs rounded-xl border-slate-200 uppercase font-mono" />
                    </div>
                    <div v-else>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Code</label>
                        <input v-model="editForm.code" type="text" class="w-full text-xs rounded-xl border-slate-200 uppercase font-mono" />
                    </div>
                    <label v-if="editForm.entity === 'states'" class="inline-flex items-center gap-2 font-semibold text-slate-700">
                        <input v-model="editForm.is_federal_capital" type="checkbox" class="rounded border-slate-300 text-blue-600" />
                        Federal Capital
                    </label>
                    <div v-if="editForm.entity === 'localities' && lgasForEditLocalityState.length" class="pt-2 border-t border-slate-100">
                        <div class="text-[10px] font-bold uppercase text-slate-500 mb-2">Linked LGAs</div>
                        <div class="flex flex-wrap gap-3">
                            <label v-for="l in lgasForEditLocalityState" :key="l.id" class="inline-flex items-center gap-1.5">
                                <input v-model="editForm.lga_ids" :value="l.id" type="checkbox" class="rounded border-slate-300 text-blue-600" />
                                {{ l.name }}
                            </label>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="editingItem = null" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
                        <button type="submit" :disabled="editForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold">Save</button>
                    </div>
                </form>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
