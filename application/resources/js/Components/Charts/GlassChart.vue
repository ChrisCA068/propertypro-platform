<script setup>
import { computed } from 'vue';
import {
    Chart as ChartJS,
    Title,
    Tooltip,
    Legend,
    BarElement,
    LineElement,
    PointElement,
    ArcElement,
    CategoryScale,
    LinearScale,
    Filler,
} from 'chart.js';
import { Bar, Line, Pie, Doughnut } from 'vue-chartjs';

ChartJS.register(
    Title,
    Tooltip,
    Legend,
    BarElement,
    LineElement,
    PointElement,
    ArcElement,
    CategoryScale,
    LinearScale,
    Filler
);

const props = defineProps({
    type: {
        type: String,
        default: 'bar',
        validator: (v) => ['bar', 'line', 'pie', 'doughnut'].includes(v),
    },
    title: {
        type: String,
        required: true,
    },
    subtitle: {
        type: String,
        default: '',
    },
    labels: {
        type: Array,
        default: () => [],
    },
    datasets: {
        type: Array,
        default: () => [],
    },
    heightClass: {
        type: String,
        default: 'h-64',
    },
});

const hasData = computed(() => {
    return props.labels.length > 0 && props.datasets.some((ds) => Array.isArray(ds.data) && ds.data.some((v) => Number(v) > 0));
});

const chartData = computed(() => ({
    labels: props.labels,
    datasets: props.datasets,
}));

const chartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: {
            display: true,
            position: 'bottom',
            labels: {
                usePointStyle: true,
                padding: 16,
                font: { size: 11, weight: '600' },
                color: '#475569',
            },
        },
        tooltip: {
            backgroundColor: 'rgba(15, 23, 42, 0.9)',
            padding: 10,
            cornerRadius: 10,
        },
    },
    scales: ['bar', 'line'].includes(props.type)
        ? {
              x: { grid: { display: false }, ticks: { color: '#64748b', font: { size: 11 } } },
              y: { beginAtZero: true, grid: { color: 'rgba(148, 163, 184, 0.15)' }, ticks: { color: '#64748b', font: { size: 11 } } },
          }
        : undefined,
}));

const componentMap = {
    bar: Bar,
    line: Line,
    pie: Pie,
    doughnut: Doughnut,
};
</script>

<template>
    <div class="glass-card p-5 flex flex-col">
        <div class="mb-4">
            <h3 class="text-sm font-bold text-slate-900">{{ title }}</h3>
            <p v-if="subtitle" class="text-xs text-slate-500 mt-0.5">{{ subtitle }}</p>
        </div>

        <div v-if="!hasData" :class="[heightClass, 'flex items-center justify-center rounded-xl bg-slate-50/70 border border-dashed border-slate-200 text-xs text-slate-400']">
            No chart data recorded yet.
        </div>

        <div v-else :class="heightClass">
            <component :is="componentMap[type]" :data="chartData" :options="chartOptions" />
        </div>
    </div>
</template>
