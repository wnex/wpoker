<template>
	<transition name="fade">
		<div v-if="users.length">
			<h4 class="d-flex justify-content-between align-items-center mb-2">
				<span class="text-muted">{{ $t("users.title") }}</span>
				<span class="badge text-bg-secondary">{{users.length}}</span>
			</h4>
			<ul class="list-group mb-3">
				<user v-for="user in sortedUsers" :key="user.id" :socket="socket" :user="user" :room="room"></user>

				<li v-if="average !== null && average != 0" class="list-group-item d-flex justify-content-between">
					<span>{{ $t('users.average') }}</span>
					<strong>{{average}}</strong>
				</li>

				<li v-if="showChart" class="list-group-item d-flex justify-content-between">
					<div class="chart-box"><chart ref="chart" :chartdata="chartData()" :options="chartOptions" :height="180" /></div>
				</li>
			</ul>
		</div>
	</transition>
</template>

<script>
	import Chart from '@/js/components/Chart.vue';
	import User from '@/js/components/User.vue';

	export default {
		props: ['socket', 'users', 'room', 'average', 'summary'],

		components: {
			User,
			Chart,
		},

		data: () => ({
			colors: ['#6574cd', '#e3342f', '#38c172', '#f6993f', '#9561e2', '#ffed4a', '#6cb2eb'],
			chartOptions: {
				maintainAspectRatio: false,
				legend: {
					'position': 'bottom',
				},
			},
		}),

		mounted: function() {
			
		},

		methods: {
			updateChart() {
				this.$nextTick(() => {
					if (this.$refs.chart) {
						this.$refs.chart.update();
					}
				});
			},

			chartData() {
				let list = [],
					count = [];

				// агрегат раскрытого раунда: работает и в анонимном режиме
				if (this.summary && this.summary.counts) {
					for (let view in this.summary.counts) {
						list.push(view);
						count.push(this.summary.counts[view]);
					}

					return {
						labels: list,
						datasets: [
							{
								label: '',
								backgroundColor: this.colors,
								data: count,
							},
						],
					};
				}

				for (var i = 0; i < this.users.length; i++) {
					if (this.users[i]['hasVote']) {
						let k = list.indexOf(this.users[i].voteView);
						if (k === -1) {
							k = list.length;
							list[k] = this.users[i].voteView;
							count[k] = 1;
						} else {
							count[k]++;
						}
					}
				}

				return {
					labels: list,
					datasets: [
						{
							label: '',
							backgroundColor: this.colors,
							data: count,
						}
					],
				};
			},
		},

		computed: {
			// график показываем, если есть что показывать: агрегат раунда или посчитанное среднее
			showChart() {
				return Boolean(this.summary && this.summary.counts) || (this.average !== null && this.average != 0);
			},

			sortedUsers() {
				return this.users.sort((a, b) => {
					if (a.isOwner && !b.isOwner) return -1;
					if (!a.isOwner && b.isOwner) return 1;

					if (a.hasVote && !b.hasVote) return -1;
					if (!a.hasVote && b.hasVote) return 1;

					if (a.name == '' && !b.name == '') return 1;
					if (!a.name == '' && b.name == '') return -1;

					return a.name.localeCompare(b.name);
				});
			},
		},

		watch: {
			average() {
				this.updateChart();
			},
			summary() {
				this.updateChart();
			},
		},
	}
</script>

<style scoped>
	.list-group-item {
		padding: 10px;
	}

	/* график распределения — компактный, а не квадрат во всю ширину колонки */
	.chart-box {
		position: relative;
		width: 100%;
		height: 180px;
	}

	.fade-enter-active {
		transition: all .5s;
	}
	.fade-enter, .fade-leave-to {
		opacity: 0;
	}
</style>
