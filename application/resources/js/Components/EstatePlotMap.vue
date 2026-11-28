<script setup>
import StatusBadge from '@/Components/StatusBadge.vue';
import { formatNgn } from '@/Utils/formatters';
import { AlertTriangle, CheckCircle2, Clock, Lock, MapPin, Ruler, ShieldAlert } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    plots: {
        type: Array,
        default: () => [],
    },
    mode: {
        type: String,
        default: 'public', // 'public' | 'admin'
    },
    canReserve: {
        type: Boolean,
        default: false,
    },
    reservingUuid: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['select', 'reserve']);

const activeBlock = ref('all');
const selectedPlotUuid = ref(props.plots[0]?.uuid || '');
const nowMs = ref(Date.now());
let countdownTimer = null;

function parseExpiryMs(raw) {
    if (!raw || typeof raw !== 'string') return null;
    const timestamp = Date.parse(raw);
    return Number.isFinite(timestamp) ? timestamp : null;
}

function formatExpiryDisplay(raw) {
    const ms = parseExpiryMs(raw);
    if (ms === null) return raw || 'Unknown expiry';
    return new Date(ms).toLocaleString();
}

function formatCountdown(totalSeconds) {
    const safe = Math.max(0, Math.floor(totalSeconds));
    const hours = Math.floor(safe / 3600);
    const minutes = Math.floor((safe % 3600) / 60);
    const seconds = safe % 60;
    const pad = (n) => String(n).padStart(2, '0');
    return `${pad(hours)}h ${pad(minutes)}m ${pad(seconds)}s`;
}

const selectedPlot = computed(() => {
    return props.plots.find((p) => p.uuid === selectedPlotUuid.value) || null;
});

const selectedPlotExpiryMs = computed(() => {
    if (!selectedPlot.value || selectedPlot.value.status !== 'reserved') return null;
    return parseExpiryMs(selectedPlot.value.reserved_until);
});

const remainingSeconds = computed(() => {
    if (selectedPlotExpiryMs.value === null) return null;
    return Math.max(0, Math.floor((selectedPlotExpiryMs.value - nowMs.value) / 1000));
});

const isReservationExpiredClientSide = computed(() => {
    return selectedPlot.value?.status === 'reserved'
        && selectedPlotExpiryMs.value !== null
        && selectedPlotExpiryMs.value <= nowMs.value;
});

const hasActiveCountdown = computed(() => {
    return props.plots.some((p) => {
        if (p.status !== 'reserved') return false;
        const expiry = parseExpiryMs(p.reserved_until);
        return expiry !== null && expiry > nowMs.value;
    });
});

function stopCountdownTimer() {
    if (countdownTimer !== null) {
        clearInterval(countdownTimer);
        countdownTimer = null;
    }
}

function syncCountdownTimer() {
    if (!hasActiveCountdown.value) {
        stopCountdownTimer();
        return;
    }
    if (countdownTimer === null) {
        countdownTimer = setInterval(() => {
            nowMs.value = Date.now();
            if (!hasActiveCountdown.value) {
                stopCountdownTimer();
            }
        }, 1000);
    }
}

onMounted(() => {
    nowMs.value = Date.now();
    syncCountdownTimer();
});

onBeforeUnmount(() => {
    stopCountdownTimer();
});

watch(
    () => props.plots,
    (newPlots) => {
        nowMs.value = Date.now();
        syncCountdownTimer();
        if (!newPlots.length) {
            selectedPlotUuid.value = '';
            return;
        }
        const stillExists = newPlots.some((p) => p.uuid === selectedPlotUuid.value);
        if (!stillExists) {
            selectedPlotUuid.value = newPlots[0].uuid;
            emit('select', newPlots[0]);
        }
    },
    { deep: true },
);

const blocks = computed(() => {
    const names = new Set();
    for (const p of props.plots) {
        if (p.block_label) names.add(p.block_label);
    }
    return Array.from(names);
});

const filteredPlots = computed(() => {
    const list = activeBlock.value === 'all'
        ? props.plots
        : props.plots.filter((p) => p.block_label === activeBlock.value);

    return [...list].sort((a, b) => {
        if ((a.grid_row || 1) !== (b.grid_row || 1)) return (a.grid_row || 1) - (b.grid_row || 1);
        return (a.grid_col || 1) - (b.grid_col || 1);
    });
});

const selectPlot = (plot) => {
    selectedPlotUuid.value = plot.uuid;
    emit('select', plot);
};

const tileClasses = (plot) => {
    const isSelected = plot.uuid === selectedPlotUuid.value;
    const ring = isSelected ? 'ring-2 ring-offset-2 ring-slate-900 scale-[1.02]' : '';
    const status = String(plot.status || '').toLowerCase();

    if (status === 'available') {
        return `${ring} bg-emerald-50 hover:bg-emerald-100 border-emerald-400 text-emerald-900`;
    }
    if (['reserved', 'payment_pending', 'partially_paid'].includes(status)) {
        return `${ring} bg-amber-50 hover:bg-amber-100 border-amber-400 text-amber-900`;
    }
    if (status === 'sold') {
        return `${ring} bg-rose-50 hover:bg-rose-100 border-rose-400 text-rose-900`;
    }
    if (status === 'allocated') {
        return `${ring} bg-blue-50 hover:bg-blue-100 border-blue-400 text-blue-900`;
    }
    return `${ring} bg-slate-100 hover:bg-slate-200 border-slate-300 text-slate-600`;
};

const dotClass = (status) => {
    if (status === 'available') return 'bg-emerald-500';
    if (['reserved', 'payment_pending', 'partially_paid'].includes(status)) return 'bg-amber-500';
    if (status === 'sold') return 'bg-rose-500';
    if (status === 'allocated') return 'bg-blue-500';
    return 'bg-slate-400';
};

const plotTileAriaLabel = (plot) => {
    const statusLabel = plot.status_label || plot.status;
    const parts = [
        `Plot ${plot.plot_number}`,
        `Status: ${statusLabel}`,
        plot.block_label ? `Block: ${plot.block_label}` : '',
        plot.area_sqm ? `${plot.area_sqm} square metres` : '',
        `Price: ${formatNgn(plot.price_ngn, 0)}`,
    ].filter(Boolean);
    return parts.join(', ');
};

const statusCounts = computed(() => {
    const counts = { available: 0, reserved: 0, allocated: 0, sold: 0, unavailable: 0 };
    for (const p of props.plots) {
        if (p.status === 'available') counts.available++;
        else if (['reserved', 'payment_pending', 'partially_paid'].includes(p.status)) counts.reserved++;
        else if (p.status === 'allocated') counts.allocated++;
        else if (p.status === 'sold') counts.sold++;
        else counts.unavailable++;
    }
    return counts;
});
</script>

<template>
    <div class="space-y-5">
        <!-- Legend & Block Filter Bar -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-slate-50 border border-slate-200/80 rounded-2xl p-4">
            <div class="flex flex-wrap items-center gap-3 text-[11px] font-bold" aria-label="Plot status legend">
                <span class="inline-flex items-center gap-1.5 text-emerald-800">
                    <span class="h-3 w-3 rounded-sm bg-emerald-500 border border-emerald-600" aria-hidden="true"></span>
                    Available ({{ statusCounts.available }})
                </span>
                <span class="inline-flex items-center gap-1.5 text-amber-800">
                    <span class="h-3 w-3 rounded-sm bg-amber-500 border border-amber-600" aria-hidden="true"></span>
                    Reserved / Pending ({{ statusCounts.reserved }})
                </span>
                <span class="inline-flex items-center gap-1.5 text-blue-800">
                    <span class="h-3 w-3 rounded-sm bg-blue-500 border border-blue-600" aria-hidden="true"></span>
                    Allocated ({{ statusCounts.allocated }})
                </span>
                <span class="inline-flex items-center gap-1.5 text-rose-800">
                    <span class="h-3 w-3 rounded-sm bg-rose-500 border border-rose-600" aria-hidden="true"></span>
                    Sold ({{ statusCounts.sold }})
                </span>
                <span class="inline-flex items-center gap-1.5 text-slate-600">
                    <span class="h-3 w-3 rounded-sm bg-slate-400 border border-slate-500" aria-hidden="true"></span>
                    Unavailable ({{ statusCounts.unavailable }})
                </span>
            </div>

            <div v-if="blocks.length > 0" class="flex items-center gap-1.5 flex-wrap" role="group" aria-label="Filter plots by block">
                <button
                    type="button"
                    @click="activeBlock = 'all'"
                    :aria-pressed="activeBlock === 'all'"
                    :class="activeBlock === 'all' ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:border-slate-300'"
                    class="px-3 py-1 rounded-lg text-[11px] font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                >
                    All Blocks
                </button>
                <button
                    v-for="blk in blocks"
                    :key="blk"
                    type="button"
                    @click="activeBlock = blk"
                    :aria-pressed="activeBlock === blk"
                    :class="activeBlock === blk ? 'bg-blue-600 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:border-slate-300'"
                    class="px-3 py-1 rounded-lg text-[11px] font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                >
                    {{ blk }}
                </button>
            </div>
        </div>

        <!-- Visual Estate Plot Grid + Detail Drawer -->
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
            <div class="xl:col-span-2 bg-white border border-slate-200/80 rounded-2xl p-4 sm:p-5">
                <div class="flex items-center justify-between gap-2 mb-3 text-xs text-slate-500">
                    <span class="font-bold text-slate-700 uppercase tracking-wider text-[11px]">Interactive Estate Layout</span>
                    <span>Select any plot parcel to inspect dimensions &amp; status</span>
                </div>

                <div
                    role="grid"
                    aria-label="Estate plot parcels"
                    class="grid gap-2.5 sm:gap-3 grid-cols-2 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-6"
                >
                    <button
                        v-for="plot in filteredPlots"
                        :key="plot.uuid"
                        type="button"
                        @click="selectPlot(plot)"
                        :aria-label="plotTileAriaLabel(plot)"
                        :aria-pressed="plot.uuid === selectedPlotUuid"
                        :class="[
                            'relative p-2.5 sm:p-3 rounded-xl border-2 text-left transition-all cursor-pointer flex flex-col justify-between min-h-[76px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2',
                            tileClasses(plot)
                        ]"
                    >
                        <div class="flex items-center justify-between gap-1 w-full">
                            <span class="font-mono font-extrabold text-xs truncate">{{ plot.plot_number }}</span>
                            <span :class="['h-2 w-2 rounded-full shrink-0', dotClass(plot.status)]" aria-hidden="true"></span>
                        </div>
                        <div class="mt-2 space-y-0.5">
                            <div v-if="plot.area_sqm" class="text-[10px] opacity-80 font-medium">{{ plot.area_sqm }} sqm</div>
                            <div class="text-[10px] font-mono font-bold truncate">{{ formatNgn(plot.price_ngn, 0) }}</div>
                        </div>
                    </button>
                </div>
            </div>

            <!-- Plot Inspector Drawer -->
            <div
                v-if="selectedPlot"
                role="region"
                :aria-label="`Inspector details for plot ${selectedPlot.plot_number}`"
                class="bg-slate-900 text-white rounded-2xl p-5 sm:p-6 space-y-4 shadow-lg border border-slate-800"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-widest text-blue-400">Selected Plot Parcel</span>
                        <h4 class="text-xl font-black font-mono mt-0.5">{{ selectedPlot.plot_number }}</h4>
                        <p v-if="selectedPlot.block_label || selectedPlot.phase_name" class="text-xs text-slate-400 mt-0.5">
                            {{ [selectedPlot.phase_name, selectedPlot.block_label].filter(Boolean).join(' • ') }}
                        </p>
                    </div>
                    <StatusBadge :status="selectedPlot.status" size="sm" />
                </div>

                <div class="p-3.5 rounded-xl bg-slate-800/70 border border-slate-700/80 space-y-1">
                    <span class="text-[10px] uppercase tracking-wider text-slate-400 font-bold">Plot Price (NGN)</span>
                    <div class="text-2xl font-black font-mono text-white">{{ formatNgn(selectedPlot.price_ngn, 0) }}</div>
                </div>

                <div class="grid grid-cols-2 gap-3 text-xs">
                    <div class="p-3 rounded-xl bg-slate-800/40 border border-slate-800">
                        <div class="flex items-center gap-1.5 text-slate-400 text-[10px] uppercase font-bold mb-1">
                            <Ruler class="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Dimensions</span>
                        </div>
                        <div class="font-semibold text-white">{{ selectedPlot.dimensions || 'Standard Plot' }}</div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-800/40 border border-slate-800">
                        <div class="flex items-center gap-1.5 text-slate-400 text-[10px] uppercase font-bold mb-1">
                            <MapPin class="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Area</span>
                        </div>
                        <div class="font-semibold font-mono text-white">{{ selectedPlot.area_sqm ? `${selectedPlot.area_sqm} sqm` : '—' }}</div>
                    </div>
                </div>

                <div v-if="selectedPlot.survey_reference" class="text-xs bg-slate-800/40 border border-slate-800 rounded-xl p-3">
                    <span class="text-[10px] text-slate-400 font-bold uppercase block">Survey Reference</span>
                    <span class="font-mono font-bold text-slate-200">{{ selectedPlot.survey_reference }}</span>
                </div>

                <!-- Live Reservation Countdown / Expired Notice -->
                <div aria-live="polite">
                    <div
                        v-if="selectedPlot.status === 'reserved' && isReservationExpiredClientSide"
                        class="flex items-start gap-2.5 text-xs text-rose-200 bg-rose-500/15 border border-rose-500/30 rounded-xl p-3"
                    >
                        <AlertTriangle class="h-4 w-4 text-rose-400 shrink-0 mt-0.5" aria-hidden="true" />
                        <div class="space-y-1">
                            <div class="font-bold text-rose-100">Reservation Window Expired — Awaiting Server Confirmation</div>
                            <p class="text-[11px] text-rose-200/90 leading-relaxed">
                                Expiry passed ({{ formatExpiryDisplay(selectedPlot.reserved_until) }}). This plot remains locked until the backend release confirms availability.
                            </p>
                        </div>
                    </div>

                    <div
                        v-else-if="selectedPlot.status === 'reserved' && selectedPlot.reserved_until"
                        class="flex items-start gap-2.5 text-xs text-amber-200 bg-amber-500/10 border border-amber-500/25 rounded-xl p-3"
                    >
                        <Clock class="h-4 w-4 text-amber-400 shrink-0 mt-0.5" aria-hidden="true" />
                        <div class="space-y-1">
                            <div class="font-bold text-amber-100">
                                {{ selectedPlot.is_reserved_by_me ? 'Reserved by you' : 'Held under temporary reservation' }}
                            </div>
                            <div v-if="remainingSeconds !== null" class="font-mono font-extrabold text-sm text-amber-300">
                                {{ formatCountdown(remainingSeconds) }} remaining
                            </div>
                            <div class="text-[11px] text-amber-200/80">
                                Expires: {{ formatExpiryDisplay(selectedPlot.reserved_until) }}
                            </div>
                        </div>
                    </div>

                    <div
                        v-else-if="selectedPlot.status === 'reserved' && !selectedPlot.reserved_until"
                        class="flex items-center gap-2 text-xs text-amber-200 bg-amber-500/10 border border-amber-500/20 rounded-xl p-3"
                    >
                        <Clock class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>Held under reservation (expiry timestamp unavailable).</span>
                    </div>
                </div>

                <!-- Public Reserve Action -->
                <template v-if="mode === 'public'">
                    <button
                        v-if="selectedPlot.status === 'available' && canReserve"
                        type="button"
                        :disabled="reservingUuid === selectedPlot.uuid"
                        @click="emit('reserve', selectedPlot)"
                        class="w-full py-3 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition shadow-md shadow-blue-600/30 flex items-center justify-center gap-2 disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400 focus-visible:ring-offset-2 focus-visible:ring-offset-slate-900"
                    >
                        <CheckCircle2 class="h-4 w-4" aria-hidden="true" />
                        <span>{{ reservingUuid === selectedPlot.uuid ? 'Locking Plot...' : 'Reserve This Plot (24h Lock)' }}</span>
                    </button>
                    <div v-else-if="selectedPlot.status === 'available' && !canReserve" class="text-[11px] text-slate-300 bg-slate-800 rounded-xl p-3 flex items-center gap-2">
                        <Lock class="h-4 w-4 text-blue-400 shrink-0" aria-hidden="true" />
                        <span>Sign in with a verified account to reserve an available plot.</span>
                    </div>
                    <div v-else class="text-[11px] text-slate-400 bg-slate-800/60 rounded-xl p-3 flex items-center gap-2">
                        <ShieldAlert class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>This plot is currently {{ selectedPlot.status_label || selectedPlot.status }} and cannot be reserved.</span>
                    </div>
                </template>

                <!-- Admin extra slot -->
                <slot name="admin-actions" :plot="selectedPlot" />
            </div>
        </div>
    </div>
</template>
