<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({
  metrics: { type: Object, required: true },
  scope: { type: String, default: 'Promosi' },
  showKosCount: { type: Boolean, default: false },
})

const period = ref('daily')
const chartContainer = ref(null)
const chartWidth = ref(640)
const chartHeight = 230
const plotLeft = 60
const plotRight = computed(() => chartWidth.value - 20)
const plotTop = 18
const plotBottom = 178
const chartMetrics = [
  { key: 'views', title: 'Tayangan promosi', unit: 'tayangan', color: '#d97752' },
  { key: 'clicks', title: 'Klik', unit: 'klik', color: '#1d1b19' },
]
const monthlyDefaults = Array.from({ length: 12 }, (_, index) => {
  const now = new Date()
  const date = new Date(now.getFullYear(), now.getMonth() - 11 + index, 1)
  const month = String(date.getMonth() + 1).padStart(2, '0')
  return {
    date: `${date.getFullYear()}-${month}-01`,
    views: 0,
    clicks: 0,
  }
})
const monthlyData = computed(() => monthlyDefaults.map((month) => {
  const source = (props.metrics?.monthly || []).find((item) => item.date?.slice(0, 7) === month.date.slice(0, 7))
  return source ? { ...month, ...source } : month
}))
const chartData = computed(() => period.value === 'daily'
  ? (props.metrics?.daily || []).slice(-7)
  : monthlyData.value)
const chartMax = computed(() => Math.max(1, ...chartData.value.flatMap((item) =>
  chartMetrics.map((metric) => Number(item[metric.key] || 0))
)))
let chartObserver

onMounted(() => {
  if (!chartContainer.value || typeof ResizeObserver === 'undefined') return
  chartObserver = new ResizeObserver(([entry]) => {
    chartWidth.value = Math.max(340, Math.round(entry.contentRect.width))
  })
  chartObserver.observe(chartContainer.value)
})

onBeforeUnmount(() => chartObserver?.disconnect())

function number(value) {
  return new Intl.NumberFormat('id-ID').format(value || 0)
}

function dateLabel(value) {
  const date = new Date(`${value}T00:00:00`)
  return period.value === 'daily'
    ? date.toLocaleDateString('id-ID', { day: '2-digit', month: 'short' })
    : date.toLocaleDateString('id-ID', { month: 'short', year: '2-digit' })
}

function pointsFor(key) {
  const values = chartData.value.map((item) => Number(item[key] || 0))
  const width = plotRight.value - plotLeft
  const height = plotBottom - plotTop

  return chartData.value.map((item, index) => {
    const value = values[index]
    return {
      date: item.date,
      label: dateLabel(item.date),
      value,
      x: chartData.value.length > 1 ? plotLeft + (index * width) / (chartData.value.length - 1) : plotLeft + width / 2,
      y: plotBottom - (value / chartMax.value) * height,
    }
  })
}

function linePath(key) {
  return pointsFor(key).map((point, index) =>
    `${index === 0 ? 'M' : 'L'} ${point.x} ${point.y}`
  ).join(' ')
}

function gridY(index) {
  return plotTop + (index * (plotBottom - plotTop)) / 3
}

function gridValue(index) {
  return Math.round((chartMax.value * (3 - index)) / 3)
}
</script>

<template>
  <section class="promotion-analytics">
    <div class="promotion-analytics-heading">
      <div class="eyebrow">{{ scope }}</div>
      <h2>Ringkasan promosi</h2>
      <p class="muted small">Angka kartu mencakup seluruh riwayat. Grafik dapat dilihat harian atau bulanan.</p>
    </div>

    <div class="stat-grid promotion-metric-cards">
      <div v-if="showKosCount" class="card stat-card">
        <div class="muted small">Kos yang mengajukan</div><div class="stat">{{ number(metrics.kos_count) }}</div>
      </div>
      <div class="card stat-card"><div class="muted small">Total pengajuan</div><div class="stat">{{ number(metrics.total) }}</div></div>
      <div class="card stat-card"><div class="muted small">Menunggu</div><div class="stat">{{ number(metrics.pending) }}</div></div>
      <div class="card stat-card"><div class="muted small">Diterima</div><div class="stat">{{ number(metrics.approved) }}</div></div>
      <div class="card stat-card"><div class="muted small">Ditolak</div><div class="stat">{{ number(metrics.rejected) }}</div></div>
      <div class="card stat-card stat-accent"><div class="muted small">Promosi aktif</div><div class="stat">{{ number(metrics.active) }}</div></div>
      <div class="card stat-card"><div class="muted small">Total tayangan</div><div class="stat">{{ number(metrics.views) }}</div></div>
      <div class="card stat-card"><div class="muted small">Total klik</div><div class="stat">{{ number(metrics.clicks) }}</div></div>
    </div>

    <div class="promotion-chart-period" role="group" aria-label="Periode grafik promosi">
      <button type="button" :class="{ active: period === 'daily' }" @click="period = 'daily'">Harian · 7 hari</button>
      <button type="button" :class="{ active: period === 'monthly' }" @click="period = 'monthly'">Bulanan · 12 bulan</button>
    </div>

    <section class="card promotion-trend-card">
      <div class="promotion-chart-heading">
        <div>
          <div class="eyebrow">{{ period === 'daily' ? '7 hari terakhir' : '12 bulan terakhir' }}</div>
          <h3>Tayangan dan klik promosi</h3>
        </div>
        <div class="promotion-chart-legend">
          <span v-for="metric in chartMetrics" :key="metric.key">
            <i :style="{ background: metric.color }"></i>{{ metric.title }}
          </span>
        </div>
      </div>
      <div v-if="chartData.length" ref="chartContainer" class="promotion-chart-scroll">
        <svg
          class="promotion-line-chart"
          :viewBox="`0 0 ${chartWidth} ${chartHeight}`"
          role="img"
          :aria-label="`Grafik garis tayangan dan klik promosi ${period === 'daily' ? 'per hari selama 7 hari' : 'per bulan selama 12 bulan'}`"
        >
          <g v-for="index in 4" :key="index">
            <line class="chart-grid-line" :x1="plotLeft" :x2="plotRight" :y1="gridY(index - 1)" :y2="gridY(index - 1)" />
            <text :x="plotLeft - 8" :y="gridY(index - 1) + 4" class="chart-value-label">{{ number(gridValue(index - 1)) }}</text>
          </g>
          <g v-for="metric in chartMetrics" :key="metric.key">
            <path :d="linePath(metric.key)" class="chart-line" :stroke="metric.color" />
            <g v-for="point in pointsFor(metric.key)" :key="point.date">
              <circle :cx="point.x" :cy="point.y" r="4" class="chart-point" :fill="metric.color">
                <title>{{ metric.title }} · {{ point.label }}: {{ number(point.value) }} {{ metric.unit }}</title>
              </circle>
            </g>
          </g>
          <g v-for="point in pointsFor('views')" :key="point.date">
            <text :x="point.x" y="214" class="chart-date-label">{{ point.label }}</text>
          </g>
        </svg>
      </div>
      <p v-else class="muted small">Data grafik belum tersedia.</p>
    </section>
  </section>
</template>

<style scoped>
.promotion-analytics { margin-bottom: 16px; }
.promotion-analytics-heading h2 { margin: 0 0 4px; }
.promotion-analytics-heading p { margin: 0 0 12px; }
.promotion-metric-cards { grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); }
.promotion-chart-period { display: flex; flex-wrap: wrap; gap: 7px; margin: 16px 0 12px; }
.promotion-chart-period button { min-height: 34px; padding: 6px 12px; border: 1px solid var(--border); border-radius: 999px; background: #fff; color: var(--muted); font: inherit; font-size: .78rem; font-weight: 700; cursor: pointer; }
.promotion-chart-period button.active { border-color: var(--ink); background: var(--ink); color: #fff; }
.promotion-trend-card { min-width: 0; margin-bottom: 0; padding: 24px; }
.promotion-chart-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
.promotion-chart-heading h3 { margin: 0; }
.promotion-chart-legend { display: flex; flex-wrap: wrap; gap: 14px; color: var(--muted); font-size: .78rem; }
.promotion-chart-legend span { display: inline-flex; align-items: center; gap: 6px; }
.promotion-chart-legend i { width: 10px; height: 10px; border-radius: 50%; }
.promotion-chart-scroll { margin-top: 14px; overflow-x: auto; }
.promotion-line-chart { display: block; width: 100%; min-width: 340px; height: 230px; overflow: visible; }
.chart-grid-line { stroke: var(--border); stroke-width: 1; }
.chart-line { fill: none; stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; }
.chart-point { stroke: #fff; stroke-width: 2; }
.chart-value-label { fill: var(--muted); font-size: 11px; text-anchor: end; }
.chart-date-label { fill: var(--muted); font-size: 12px; text-anchor: middle; }
</style>
