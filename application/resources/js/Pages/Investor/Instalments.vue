<template>
  <div>
    <h1 class="text-2xl font-bold mb-4">Your Instalment Plans</h1>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
      <KpiStat title="Total Due" :value="totals.total_due" />
      <KpiStat title="Paid" :value="totals.total_paid" />
      <KpiStat title="Outstanding" :value="totals.outstanding" />
      <KpiStat title="Next Due" :value="nextDue" />
    </div>

    <div class="flex space-x-2 mb-4">
      <button
        v-for="s in statuses"
        :key="s"
        :class="['px-3 py-1 rounded', filterStatus===s ? 'bg-royal-600 text-white' : 'bg-gray-200']"
        @click="filterStatus = s"
      >{{ s }}</button>
      <button class="px-3 py-1 rounded bg-gray-200" @click="filterStatus = null">All</button>
    </div>

    <DataTable :columns="columns" :data="filteredInstalments" />
  </div>
</template>

<script>
import { ref, computed, onMounted } from 'vue'
import { usePage } from '@inertiajs/inertia-vue3'
import KpiStat from '@/Components/KpiStat.vue'
import DataTable from '@/Components/DataTable.vue'

export default {
  components: { KpiStat, DataTable },
  setup() {
    const { props } = usePage()
    const instalments = ref(props.instalments || [])
    const filterStatus = ref(null)
    const statuses = ['pending', 'paid', 'overdue']

    const totals = computed(() => {
      const total_due = instalments.value.reduce((sum, i) => sum + parseFloat(i.amount_due), 0)
      const total_paid = instalments.value.reduce((sum, i) => sum + parseFloat(i.amount_paid), 0)
      return {
        total_due: total_due.toFixed(2),
        total_paid: total_paid.toFixed(2),
        outstanding: (total_due - total_paid).toFixed(2),
      }
    })

    const nextDue = computed(() => {
      const upcoming = instalments.value
        .filter(i => i.status !== 'paid')
        .sort((a, b) => new Date(a.due_date) - new Date(b.due_date))
      return upcoming.length ? upcoming[0].due_date : 'None'
    })

    const filteredInstalments = computed(() => {
      if (!filterStatus.value) return instalments.value
      return instalments.value.filter(i => i.status === filterStatus.value)
    })

    const columns = [
      { label: 'Property', accessor: row => row.investment?.property?.title },
      { label: 'Instalment #', accessor: 'id' },
      { label: 'Amount Due', accessor: 'amount_due' },
      { label: 'Amount Paid', accessor: 'amount_paid' },
      { label: 'Balance', accessor: row => (row.amount_due - row.amount_paid).toFixed(2) },
      { label: 'Due Date', accessor: 'due_date' },
      { label: 'Paid Date', accessor: 'paid_at' },
      { label: 'Status', accessor: 'status' },
      {
        label: 'Action',
        accessor: row => {
          if (row.status !== 'paid') {
            return `<a href=\"${route('investor.instalments.pay', row.id)}\" class=\"text-blue-600\">Pay</a>`
          }
          return ''
        },
        html: true,
      },
    ]

    return { instalments, filterStatus, statuses, totals, nextDue, filteredInstalments, columns }
  },
}
</script>

<style scoped>
/* Tailwind utilities drive most styling */
</style>
