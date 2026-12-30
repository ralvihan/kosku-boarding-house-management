<script setup>
import { computed, ref, watch } from 'vue'
import Pagination from '@/components/kosku/Pagination.vue'

const props = defineProps({
  items: { type: Array, required: true },
  searchKeys: { type: Array, default: () => [] },
  filterKey: { type: String, default: '' },
  filters: { type: Array, default: () => [] },
  priorityKey: { type: String, default: 'status' },
  priorityValues: { type: Array, default: () => ['pending', 'pending_verification'] },
  pageSize: { type: Number, default: 10 },
  searchPlaceholder: { type: String, default: 'Cari data tabel...' },
  initialFilter: { type: String, default: '' },
})

const search = ref('')
const filter = ref(props.initialFilter)
const page = ref(1)

const filteredItems = computed(() => {
  const query = search.value.trim().toLocaleLowerCase()
  const priority = new Map(props.priorityValues.map((value, index) => [value, index]))
  return props.items
    .map((item, index) => ({ item, index }))
    .sort((a, b) => {
      const aPriority = priority.get(a.item[props.priorityKey]) ?? priority.size
      const bPriority = priority.get(b.item[props.priorityKey]) ?? priority.size
      return aPriority - bPriority || a.index - b.index
    })
    .map(({ item }) => item)
    .filter((item) => {
      const filterMatches = !filter.value || item[props.filterKey] === filter.value
      const searchMatches = !query || props.searchKeys.some((key) =>
        String(item[key] ?? '').toLocaleLowerCase().includes(query)
      )
      return filterMatches && searchMatches
    })
})
const pageCount = computed(() => Math.max(1, Math.ceil(filteredItems.value.length / props.pageSize)))
const visibleItems = computed(() => filteredItems.value.slice((page.value - 1) * props.pageSize, page.value * props.pageSize))

watch([search, filter], () => { page.value = 1 })
watch(pageCount, (count) => {
  if (page.value > count) page.value = count
})
</script>

<template>
  <div class="data-table">
    <div class="data-table-controls">
      <input v-model="search" type="search" :placeholder="searchPlaceholder" :aria-label="searchPlaceholder" />
      <select v-if="filterKey && filters.length" v-model="filter" aria-label="Filter data tabel">
        <option value="">Semua</option>
        <option v-for="option in filters" :key="option.value" :value="option.value">{{ option.label }}</option>
      </select>
    </div>
    <slot :search="search" :filter="filter" :items="visibleItems" :total="filteredItems.length" :page="page" :page-count="pageCount" />
    <Pagination v-model="page" :total="pageCount" />
  </div>
</template>

<style scoped>
.data-table { min-width: 0; }
.data-table-controls { display: flex; align-items: center; justify-content: flex-start; gap: 10px; margin: 16px 0; }
.data-table-controls input { flex: none; width: 320px; }
.data-table-controls select { flex: none; width: 180px; }
@media (max-width: 560px) {
  .data-table-controls { align-items: stretch; flex-direction: column; }
  .data-table-controls input, .data-table-controls select { width: 100%; }
}
</style>
