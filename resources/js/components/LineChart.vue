<script>
	import { Line } from 'vue-chartjs'

	export default {
		extends: Line,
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
