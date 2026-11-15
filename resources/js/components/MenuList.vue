<template>
	<div class="collapse navbar-collapse" id="navbarNav">
		<ul class="navbar-nav">
			<li v-for="item in list" :key="item.route" class="nav-item" :class="{active: isCurrent(item.route)}">
				<router-link class="nav-link" :to="{name: item.route, params: item.params}">
					{{ $t(item.title) }}<span v-if="isCurrent(item.route)" class="sr-only">{{ $t('nav.current') }}</span>
				</router-link>
			</li>
		</ul>
	</div>
</template>

<script>
	export default {
		props: [],

		data () {
			return {
				list: [
					{
						title: 'nav.home',
						route: 'home',
						params: {},
					},
					{
						title: 'nav.news',
						route: 'news',
						params: {},
					},
					{
						title: 'nav.about',
						route: 'about',
						params: {},
					},
				],
			}
		},

		created () {
			
		},

		methods: {
			isCurrent(route) {
				return this.$route.name === route;
			},
		},
	}
</script>

<style>
	
</style>
