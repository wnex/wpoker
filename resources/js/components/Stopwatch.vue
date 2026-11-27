<template>
	<div class="stopwatch" :title="clock && clock.partial ? $t('stats.clock_partial') : null">{{ display }}</div>
</template>

<script>
export default {
	props: { clock: { type: Object, default: null } },

	data: () => ({ elapsed: null, interval: null }),

	watch: {
		clock: {
			immediate: true,
			handler(clock) {
				clearInterval(this.interval);
				this.interval = null;
				this.elapsed = clock?.seconds ?? null;
				if (clock?.running && this.elapsed !== null) {
					const received = performance.now();
					this.interval = setInterval(() => {
						this.elapsed = clock.seconds + Math.floor((performance.now() - received) / 1000);
					}, 250);
				}
			},
		},
	},

	beforeDestroy() {
		clearInterval(this.interval);
	},

	computed: {
		display() {
			if (this.elapsed === null) return '—';
			const hours = Math.floor(this.elapsed / 3600);
			const minutes = Math.floor(this.elapsed / 60) % 60;
			const seconds = this.elapsed % 60;
			const time = [minutes, seconds].map((value) => String(value).padStart(2, '0')).join(':');
			return (this.clock.partial ? '≥ ' : '') + (hours > 0 ? hours + ':' : '') + time;
		},
	},
}
</script>
