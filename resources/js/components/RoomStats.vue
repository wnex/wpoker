<template>
	<div class="modal fade" id="statsModal" tabindex="-1" aria-labelledby="statsModalLabel" aria-hidden="true">
		<div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="statsModalLabel">{{ $t('stats.title') }}</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
				</div>
				<div class="modal-body">
					<p v-if="!totals || totals.tasks === 0" class="text-muted mb-0">{{ $t('stats.empty') }}</p>

					<template v-if="totals && totals.tasks > 0">
						<div class="row g-2 mb-2">
							<div v-for="card in cards" :key="card.label" class="col-6 col-md-3">
								<div class="border rounded p-2 h-100">
									<div class="text-muted small">{{ card.label }}</div>
									<div class="fw-semibold">{{ card.value }}</div>
								</div>
							</div>
						</div>

						<p v-if="totals.incomplete_timing > 0" class="text-muted small">{{ $t('stats.partial_note', { count: totals.incomplete_timing }) }}</p>

						<h6 class="mt-3">{{ $t('stats.chart_distribution') }}</h6>
						<div class="chart-box">
							<chart ref="distribution" :chartdata="distributionData" :options="doughnutOptions" :height="220"></chart>
						</div>

						<h6 class="mt-3">{{ $t('stats.chart_time') }}</h6>
						<div class="chart-box">
							<line-chart ref="time" :chartdata="timeData" :options="lineOptions" :height="220"></line-chart>
						</div>

						<h6 class="mt-3">{{ $t('stats.chart_consistency') }}</h6>
						<div class="chart-box">
							<line-chart ref="consistency" :chartdata="consistencyData" :options="lineOptions" :height="220"></line-chart>
						</div>

						<h6 class="mt-3">{{ $t('stats.chart_rounds') }}</h6>
						<div class="chart-box">
							<bar-chart ref="rounds" :chartdata="roundsData" :options="barOptions" :height="220"></bar-chart>
						</div>

						<template v-if="roundTasks.length > 0">
							<h6 class="mt-3 d-flex justify-content-between align-items-center">
								<span>{{ $t('stats.chart_round_votes') }}</span>
								<select v-model.number="roundTaskId" class="form-select form-select-sm w-auto">
									<option v-for="task in roundTasks" :key="task.id" :value="task.id">{{ taskLabel(task) }}</option>
								</select>
							</h6>
							<div class="chart-box">
								<bar-chart ref="roundVotes" :chartdata="roundVotesData" :options="stackedOptions" :height="220"></bar-chart>
							</div>
						</template>

						<h6 class="mt-3">{{ $t('stats.chart_team_vs_confirmed') }}</h6>
						<div class="chart-box">
							<bar-chart ref="team" :chartdata="teamData" :options="barOptions" :height="220"></bar-chart>
						</div>

						<h6 class="mt-4">{{ $t('stats.records') }}</h6>
						<ul class="list-group mb-2">
							<li v-for="record in records" :key="record.key" class="list-group-item d-flex justify-content-between">
								<span>{{ $t('records.' + record.key) }}</span>
								<span class="text-end">
									<strong>{{ recordValue(record) }}</strong>
									<small class="text-muted d-block">{{ recordTasks(record) }}</small>
								</span>
							</li>
							<li v-if="records.length === 0" class="list-group-item text-muted">{{ $t('stats.no_records') }}</li>
						</ul>

						<h6 class="mt-3">{{ $t('stats.insights') }}</h6>
						<ul class="list-group mb-2">
							<li v-for="insight in insights" :key="insight.key" class="list-group-item">
								{{ insightText(insight) }}
							</li>
							<li v-if="insights.length === 0" class="list-group-item text-muted">{{ $t('stats.no_insights') }}</li>
						</ul>
					</template>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ $t('stats.close') }}</button>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
	import Chart from '@/js/components/Chart.vue';
	import LineChart from '@/js/components/LineChart.vue';
	import BarChart from '@/js/components/BarChart.vue';

	export default {
		props: ['socket', 'room', 'stats'],

		components: {
			Chart,
			LineChart,
			BarChart,
		},

		data: () => ({
			colors: ['#6574cd', '#e3342f', '#38c172', '#f6993f', '#9561e2', '#ffed4a', '#6cb2eb', '#1db6a1'],
			roundTaskId: null,
			doughnutOptions: { legend: { position: 'bottom' }, maintainAspectRatio: false },
			lineOptions: {
				legend: { position: 'bottom' },
				maintainAspectRatio: false,
				scales: { yAxes: [{ ticks: { beginAtZero: true } }] },
			},
			barOptions: {
				legend: { display: false },
				maintainAspectRatio: false,
				scales: { yAxes: [{ ticks: { beginAtZero: true, precision: 0 } }] },
			},
			stackedOptions: {
				legend: { position: 'bottom' },
				maintainAspectRatio: false,
				scales: { xAxes: [{ stacked: true }], yAxes: [{ stacked: true, ticks: { beginAtZero: true, precision: 0 } }] },
			},
		}),

		mounted() {
			let modal = document.getElementById('statsModal');

			if (modal) {
				modal.addEventListener('shown.bs.modal', this.refresh);
			}
		},

		destroyed() {
			let modal = document.getElementById('statsModal');

			if (modal) {
				modal.removeEventListener('shown.bs.modal', this.refresh);
			}
		},

		methods: {
			// графики нужно пересобирать при открытии: в скрытом окне ширина холста нулевая
			refresh() {
				this.$nextTick(() => {
					let charts = ['distribution', 'time', 'consistency', 'rounds', 'roundVotes', 'team'];

					for (let i = 0; i < charts.length; i++) {
						let ref = this.$refs[charts[i]];

						if (ref && ref.update) {
							ref.update();
						}
					}
				});
			},

			taskLabel(task) {
				return '#' + task.order + ' ' + (task.text || '');
			},

			ratedTasks() {
				return this.tasks.filter((task) => task.point !== null && task.point !== undefined);
			},

			minutes(seconds) {
				if (seconds === null || seconds === undefined) {
					return null;
				}

				return seconds / 60;
			},

			taskById(id) {
				for (let i = 0; i < this.tasks.length; i++) {
					if (this.tasks[i].id === id) {
						return this.tasks[i];
					}
				}

				return null;
			},

			humanTime(seconds) {
				if (seconds === null || seconds === undefined) {
					return '—';
				}

				let minutes = Math.floor(seconds / 60),
					rest = seconds % 60;

				if (minutes === 0) {
					return rest + ' ' + this.$t('stats.seconds');
				}

				return minutes + ' ' + this.$t('stats.minutes') + (rest > 0 ? ' ' + rest + ' ' + this.$t('stats.seconds') : '');
			},

			insightText(insight) {
				const params = { ...insight.params };
				if (typeof params.percent === 'number') {
					params.percent = new Intl.NumberFormat(this.$locale(), { maximumFractionDigits: 1 }).format(params.percent);
				}
				return this.$t('insights.' + insight.key, params);
			},

			measuredTime(seconds) {
				return (seconds != null && this.totals.incomplete_timing > 0 ? '≥ ' : '') + this.humanTime(seconds);
			},

			recordValue(record) {
				if (record.unit === 'seconds') {
					return this.humanTime(record.value);
				}

				return record.value;
			},

			recordTasks(record) {
				let labels = [];

				for (let i = 0; i < record.task_ids.length && i < 3; i++) {
					let task = this.taskById(record.task_ids[i]);
					labels.push(task ? this.taskLabel(task) : ('#' + record.task_ids[i]));
				}

				if (record.task_ids.length > 3) {
					labels.push(this.$t('stats.more_tasks', { count: record.task_ids.length - 3 }));
				}

				return labels.join(' · ');
			},
		},

		computed: {
			totals() {
				return this.stats ? this.stats.totals : null;
			},

			tasks() {
				return this.stats && this.stats.tasks ? this.stats.tasks : [];
			},

			records() {
				return this.stats && this.stats.records ? this.stats.records : [];
			},

			insights() {
				return this.stats && this.stats.insights ? this.stats.insights : [];
			},

			cards() {
				if (!this.totals) {
					return [];
				}

				let totals = this.totals,
					cards = [
						{ label: this.$t('stats.tasks'), value: totals.tasks },
						{ label: this.$t('stats.rated'), value: totals.rated },
						{ label: this.$t('stats.unrated'), value: totals.unrated },
						{ label: this.$t('stats.total_time'), value: this.measuredTime(totals.total_seconds) },
						{ label: this.$t('stats.avg_task_time'), value: this.humanTime(totals.avg_task_seconds) },
						{ label: this.$t('stats.voting_time'), value: this.measuredTime(totals.voting_seconds) },
						{ label: this.$t('stats.discussion_time'), value: this.measuredTime(totals.discussion_seconds) },
						{ label: this.$t('stats.avg_rounds'), value: totals.avg_rounds === null ? '—' : totals.avg_rounds },
						{ label: this.$t('stats.avg_distinct'), value: totals.avg_distinct_views === null ? '—' : totals.avg_distinct_views },
						{
							label: this.$t('stats.unanimous'),
							value: totals.unanimous + (totals.unanimous_percent === null ? '' : ' (' + totals.unanimous_percent + '%)'),
						},
						{ label: this.$t('stats.revoted'), value: totals.revoted },
						{ label: this.$t('stats.top_view'), value: totals.top_view === null ? '—' : totals.top_view },
					];

				if (totals.numeric_points) {
					cards.push({ label: this.$t('stats.points_sum'), value: totals.points_sum });
				}

				return cards;
			},

			distributionData() {
				let views = Object.keys(this.totals ? this.totals.distribution : {});

				return {
					labels: views,
					datasets: [{
						backgroundColor: this.colors,
						data: views.map((view) => this.totals.distribution[view]),
					}],
				};
			},

			timeData() {
				const timed = this.tasks.filter((task) => task.rounds > 0 || task.point != null);

				return {
					labels: timed.map((task) => '#' + task.order + (task.timing_partial ? '*' : '')),
					datasets: [
						{
							label: this.$t('stats.voting_time'),
							borderColor: this.colors[0],
							backgroundColor: this.colors[0],
							fill: false,
							data: timed.map((task) => this.minutes(task.voting_seconds)),
						},
						{
							label: this.$t('stats.discussion_time'),
							borderColor: this.colors[3],
							backgroundColor: this.colors[3],
							fill: false,
							data: timed.map((task) => this.minutes(task.discussion_seconds)),
						},
					],
				};
			},

			consistencyData() {
				let rated = this.ratedTasks();

				return {
					labels: rated.map((task) => '#' + task.order),
					datasets: [{
						label: this.$t('stats.avg_distinct'),
						borderColor: this.colors[1],
						backgroundColor: this.colors[1],
						fill: false,
						data: rated.map((task) => task.distinct),
					}],
				};
			},

			roundsData() {
				const attempted = this.tasks.filter((task) => task.rounds > 0);

				return {
					labels: attempted.map((task) => '#' + task.order),
					datasets: [{
						backgroundColor: this.colors[4],
						data: attempted.map((task) => task.rounds),
					}],
				};
			},

			roundTasks() {
				return this.ratedTasks().filter((task) => task.round_series.length > 1);
			},

			roundVotesData() {
				let task = this.taskById(this.roundTaskId);

				if (!task) {
					return { labels: [], datasets: [] };
				}

				let views = [];

				for (let i = 0; i < task.round_series.length; i++) {
					let counts = task.round_series[i].counts;

					for (let view in counts) {
						if (views.indexOf(view) === -1) {
							views.push(view);
						}
					}
				}

				return {
					labels: task.round_series.map((round) => this.$t('stats.round') + ' ' + round.round),
					datasets: views.map((view, index) => ({
						label: view,
						backgroundColor: this.colors[index % this.colors.length],
						data: task.round_series.map((round) => round.counts[view] || 0),
					})),
				};
			},

			teamData() {
				// Сравниваем то, что выбрала команда, с тем, что подтвердил владелец.
				// «Первоначальная» оценка отличалась от подтверждённой только после
				// переоценки задачи, поэтому в обычной комнате столбцы совпадали и
				// ничего не показывали.
				let numeric = this.ratedTasks().filter((task) => isFinite(parseFloat(task.average)) && isFinite(parseFloat(task.point)));

				return {
					labels: numeric.map((task) => '#' + task.order),
					datasets: [
						{
							label: this.$t('stats.team_average'),
							backgroundColor: this.colors[6],
							data: numeric.map((task) => parseFloat(task.average)),
						},
						{
							label: this.$t('stats.confirmed'),
							backgroundColor: this.colors[2],
							data: numeric.map((task) => parseFloat(task.point)),
						},
					],
				};
			},
		},

		watch: {
			stats() {
				this.refresh();

				// выбор задачи для графика по раундам
				if (this.roundTasks.length > 0 && !this.taskById(this.roundTaskId)) {
					this.roundTaskId = this.roundTasks[0].id;
				}
			},
		},
	}
</script>

<style scoped>
	.chart-box {
		position: relative;
		height: 220px;
	}
</style>
