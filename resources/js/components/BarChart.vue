<script>
	import { Bar } from 'vue-chartjs'

	export default {
		extends: Bar,
		props: ['chartdata', 'options'],

		mounted () {
			this.update();
		},

		methods: {
			update() {
				this.renderChart(this.chartdata, this.options);
			},
		},

		watch: {
			chartdata() {
				this.update();
			},
		},
	}
</script>
