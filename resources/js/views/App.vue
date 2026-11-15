<template>
	<div>
		<nav class="navbar navbar-expand-lg navbar-dark mb-3">
			<div class="container">
				<router-link link :to="{name: 'home'}" class="navbar-brand">
					<img class="logo" :src="'/images/logo_header.png'">
				</router-link>
				<h1 style="display: none;">Planning Poker</h1>
				<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
					<span class="navbar-toggler-icon"></span>
				</button>
				
				<menu-list></menu-list>
				<div class="dropdown ms-auto bd-mode-toggle">
					<button class="btn btn-link text-white text-decoration-none dropdown-toggle d-flex align-items-center px-2"
						id="bd-theme" type="button" aria-expanded="false" data-bs-toggle="dropdown" :aria-label="$t('theme.toggle')">
						<svg class="bi my-1 theme-icon-active" width="1em" height="1em"><use href="#moon-stars-fill"></use></svg>
						<span class="visually-hidden" id="bd-theme-text">{{ $t('theme.toggle') }}</span>
					</button>
					<ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="bd-theme-text">
						<li>
							<button type="button" class="dropdown-item d-flex align-items-center" data-bs-theme-value="light" aria-pressed="false">
								<svg class="bi me-2 opacity-50 theme-icon" width="1em" height="1em"><use href="#sun-fill"></use></svg>
								{{ $t('theme.light') }}
								<svg class="bi ms-auto d-none" width="1em" height="1em"><use href="#check2"></use></svg>
							</button>
						</li>
						<li>
							<button type="button" class="dropdown-item d-flex align-items-center active" data-bs-theme-value="dark" aria-pressed="true">
								<svg class="bi me-2 opacity-50 theme-icon" width="1em" height="1em"><use href="#moon-stars-fill"></use></svg>
								{{ $t('theme.dark') }}
								<svg class="bi ms-auto d-none" width="1em" height="1em"><use href="#check2"></use></svg>
							</button>
						</li>
						<li>
							<button type="button" class="dropdown-item d-flex align-items-center" data-bs-theme-value="auto" aria-pressed="false">
								<svg class="bi me-2 opacity-50 theme-icon" width="1em" height="1em"><use href="#circle-half"></use></svg>
								{{ $t('theme.auto') }}
								<svg class="bi ms-auto d-none" width="1em" height="1em"><use href="#check2"></use></svg>
							</button>
						</li>
					</ul>
				</div>
				<div class="dropdown ms-1">
					<button class="btn btn-link text-white text-decoration-none dropdown-toggle d-flex align-items-center px-2"
						type="button" data-bs-toggle="dropdown" aria-expanded="false" :aria-label="$t('language.label')">
						<span class="text-uppercase small fw-semibold">{{ locale }}</span>
					</button>
					<ul class="dropdown-menu dropdown-menu-end shadow">
						<li>
							<a class="dropdown-item" :class="{active: locale === 'en'}" href="/locale/en">{{ $t('language.en') }}</a>
						</li>
						<li>
							<a class="dropdown-item" :class="{active: locale === 'ru'}" href="/locale/ru">{{ $t('language.ru') }}</a>
						</li>
					</ul>
				</div>
			</div>
		</nav>
		
		<div class="container">
			<router-view :socket="socket"></router-view>
			
			<footer class="my-5 pt-5 text-muted text-center text-small">
				<statistics :socket="socket" :refresh-every="300"></statistics>
				<p class="mb-1">© {{new Date().getFullYear() > 2020 ? '2020-'+new Date().getFullYear() : new Date().getFullYear()}} wNex</p>
				<ul class="list-inline">
					<li class="list-inline-item"><a href="#"></a></li>
				</ul>
			</footer>
		</div>
		
		<div v-if="disconnect" class="disconnect-alert alert alert-danger" role="alert">
			Connecting...
		</div>
		
	</div>
</template>

<script>
	import Socket from '@/js/modules/Socket.ts';
	import MenuList from '@/js/components/MenuList.vue';
	import Statistics from '@/js/components/Statistics.vue';

	export default {
		data: () => ({
			name: '',
			socket: null,
			disconnect: false,
		}),

		components: {
			MenuList,
			Statistics,
		},

		created() {
			this.socket = new Socket(document.body.dataset.socket);
			
			this.socket.onOpen(this.onConnected);
			this.socket.onClose(this.onDisconnected);
		},

		destroyed() {
			this.socket.offOpen(this.onConnected);
			this.socket.offClose(this.onDisconnected);
		},

		mounted() {
			if (localStorage.name) {
				this.name = localStorage.name;
			}
		},

		computed: {
			locale() {
				return this.$locale();
			},
		},

		methods: {
			onConnected() {
				this.disconnect = false;
				
				this.socket.send({
					'action': 'user.connect',
					'name': this.name,
					'uid': this.$root.getUser(),
				});
			},
			
			onDisconnected() {
				this.disconnect = true;
			},
			
			changedName(value) {
				localStorage.name = this.name = value;
			},
			
			
		},
	}
</script>
