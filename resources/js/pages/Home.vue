<template>
	<div class="row">
		<div class="col-md-8 order-md-1">
			<h4 class="mb-3">{{ $t('home.your_rooms') }}</h4>
			<form @submit.prevent="createRoom" class="mb-4">
				<text-error :text="roomErrorText"></text-error>
				<div class="input-group">
					<input type="text" v-model="nameNewRoom" class="form-control" :placeholder="$t('home.room_name')">
						<button type="submit" class="btn btn-primary">{{ $t('home.create_room') }}</button>
				</div>
				<small class="text-muted">
					{{ $t('home.recaptcha') }}
						<a href="https://policies.google.com/privacy" rel="nofollow" target="_blank">{{ $t('home.privacy') }}</a> {{ $t('home.and') }}
						<a href="https://policies.google.com/terms" rel="nofollow" target="_blank">{{ $t('home.terms') }}</a> {{ $t('home.apply') }}
				</small>
			</form>

			<ul v-if="rooms.length > 0" class="list-group mb-3">
				<li v-for="room in rooms" class="list-group-item d-flex justify-content-between lh-condensed">
					<span>
						<router-link link :to="{name: 'room', params: {hash: room.hash}}" style="cursor: pointer;">
							<h6 class="my-0">{{room.name}}</h6>
						</router-link>
						<small class="text-muted">
							{{ $t('home.set') }} {{ $cardset(room.cardset ? room.cardset.name : 'Default') }} &bull;
							{{ $t('home.updated_at') }} <timer :created="room.updated_at"></timer></small>
					</span>
					<span>
						<span class="badge wn-button" @click="setPassword(room.id)" :title="$t('home.set_password')">
							<i class="fa fa-fw" :class="{'fa-unlock': !room.hasPassword, 'fa-lock': room.hasPassword}" aria-hidden="true"></i>
						</span>
						<span class="badge wn-button" @click="cloneRoom(room.id, room.name)" :title="$t('home.clone_room')">
							<i class="fa fa-fw fa-clone" aria-hidden="true"></i>
						</span>
						<span class="badge wn-button" @click="deleteRoom(room.id)" :title="$t('home.delete_room')">
							<i class="fa fa-fw fa-trash-o" aria-hidden="true"></i>
						</span>
					</span>
				</li>
			</ul>
		</div>
		<div class="col-md-4 order-md-2 mb-4">
			<h4 class="d-flex justify-content-between align-items-center mb-3">{{ $t('home.your_name') }}</h4>

			<form @submit.prevent="saveName" class="mb-4">
				<text-error :text="changeNameErrorText"></text-error>
				<div class="input-group">
					<input type="text" v-model="name" class="form-control" :placeholder="$t('home.name_placeholder')">
						<button type="submit" class="btn btn-secondary">{{ $t('home.save') }}</button>
				</div>
			</form>

			<h4 class="d-flex justify-content-between align-items-center mb-3">{{ $t('home.secret_uuid') }}</h4>
			<div class="input-group mb-3">
				<input :type="uidVisibility ? 'text' : 'password'" @focus="$event.target.select()" :value="$root.getUser()" readonly class="form-control">
					<button @click="uidVisibility = !uidVisibility" type="button" class="btn btn-outline-secondary">
						<i class="fa" :class="{'fa-eye': !uidVisibility, 'fa-eye-slash': uidVisibility}" aria-hidden="true"></i>
					</button>
					<button @click="changeUid" type="button" class="btn btn-outline-secondary">
						<i class="fa fa-pencil-square-o" aria-hidden="true"></i>
					</button>
					<button @click="copyUid" type="button" class="btn btn-outline-secondary">{{ $t('home.copy') }}</button>
			</div>
			<div class="mb-4">
				<p>{{ $t('home.uuid_help_1') }}</p>
				<p>{{ $t('home.uuid_help_2') }}</p>
				<p>{{ $t('home.uuid_help_3') }}</p>
			</div>

			<h4 v-if="visitHistory.length > 0" class="d-flex justify-content-between align-items-center mb-3">{{ $t('home.visit_history') }}</h4>
			<div v-if="visitHistory.length > 0">
				<div v-for="room in visitHistory">
					<router-link link :to="{name: 'room', params: {hash: room.hash}}" style="cursor: pointer;">
						<h6 class="my-0">{{room.name}}</h6>
					</router-link>
					<hr>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
	import Timer from '@/js/components/Timer.vue';
	import { readUsername, saveUsername } from '@/js/modules/Username.js';
	import TextError from '@/js/components/TextError.vue';
	import { validate as uuidValidate } from 'uuid';
	import { load as recaptchaLoad } from 'recaptcha-v3';

	export default {
		props: ['socket'],

		components: {
			Timer,
			TextError,
		},

		data: () => ({
			rooms: [],
			visitHistory: [],
			name: '',
			roomErrorText: null,
			changeNameErrorText: null,
			nameNewRoom: '',
			loading: false,
			uidVisibility: false,
		}),

		created: function() {
			this.name = readUsername();

			if (localStorage.rooms) {
				this.rooms = JSON.parse(localStorage.rooms);
			}

			if (localStorage.visitHistory) {
				this.visitHistory = JSON.parse(localStorage.visitHistory);
			}

			this.roomsUpdate();
		},

		mounted: function() {
			if(this.$route.query.kicked) {
				this.$nextTick(() => {
					console.log('Kicked you out.');
				});
			}

			this.$root.setTitle();
		},

		methods: {
			roomsUpdate() {
				let promise = this.socket.request('room.get', {
					owner: this.$root.getUser(),
				}).then((result) => {
					this.rooms = result.data;
					localStorage.rooms = JSON.stringify(this.rooms);
				});
			},

			saveName() {
				const name = saveUsername(this.name);
				if (name === '') {
					this.changeNameErrorText = this.$t('errors.empty_name');
					return false;
				}

				this.name = name;
				if (this.socket.isOpen()) {
					this.socket.send({ action: 'room.user.changeName', room: '', name });
				}
				this.changeNameErrorText = null;
			},

			async captchaVerify(action) {
				// ключ приходит из .env (RECAPTCHA_V3_SITE_KEY) через app.blade.php,
				// чтобы не держать его захардкоженным в бандле
				const recaptcha = await recaptchaLoad(window.recaptchaSiteKey);
				const token = await recaptcha.execute('room/create');

				let verify = await this.socket.request('captcha.verify', {
					action: action,
					token: token,
				});

				return verify.data.success;
			},

			async createRoom() {
				if (this.nameNewRoom === '') {
					this.roomErrorText = this.$t('errors.empty_name');
					return false;
				}

				if (!this.captchaVerify('room/create')) {
					return false;
				}

				let promise = this.socket.request('room.create', {
					name: this.nameNewRoom,
					owner: this.$root.getUser(),
				}).then((result) => {
					this.rooms.unshift(result.data);
					localStorage.rooms = JSON.stringify(this.rooms);
					this.nameNewRoom = '';
				});

				this.roomErrorText = null;
			},

			async cloneRoom(id, cloneName) {
				let name = prompt(this.$t('prompts.new_room_name'), cloneName);

				if (name === '') {
					return false;
				}

				if (!this.captchaVerify('room/create')) {
					return false;
				}

				let promise = this.socket.request('room.create', {
					name: name,
					owner: this.$root.getUser(),
					clone: id,
				}).then((result) => {
					this.rooms.unshift(result.data);
					localStorage.rooms = JSON.stringify(this.rooms);
				});
			},

			deleteRoom(id) {
				if (confirm(this.$t('confirm.delete_room'))) {
					let promise = this.socket.request('room.delete', {
						id: id,
						owner: this.$root.getUser(),
					}).then((result) => {
						for (var i = 0; i < this.rooms.length; i++) {
							if (this.rooms[i].id == id) {
								this.rooms.splice(i, 1);
								break;
							}
						}
						localStorage.rooms = JSON.stringify(this.rooms);
					});
				}
			},

			setPassword(id) {
				let password = prompt(this.$t('prompts.room_password'));

				if (password !== null) {
					let promise = this.socket.request('room.update', {
						id: id,
						owner: this.$root.getUser(),
						password: password,
					})
						.then((result) => {
							for (var i = 0; i < this.rooms.length; i++) {
								if (this.rooms[i].id == result.data.id) {
									this.rooms.splice(i, 1, result.data);
									break;
								}
							}
							localStorage.rooms = JSON.stringify(this.rooms);
						});
				}
			},

			copyUid() {
				global.navigator.clipboard.writeText(this.$root.getUser());
			},

			changeUid() {
				let uid = prompt(this.$t('prompts.uid'));

				if (uid === null || uid === '') {
					return alert(this.$t('errors.empty_uid'));
				}

				if (!uuidValidate(uid)) {
					return alert(this.$t('errors.invalid_uid'));
				}

				if (confirm(this.$t('confirm.rebind'))) {
					let promise = this.socket.request('room.rebind', {
						owner: this.$root.getUser(),
						new_uid: uid,
					}).then((result) => {
						if (result.data) {
							this.$cookies.set('uid', uid, 10000000*60);
							this.roomsUpdate();
						}
					});
				}
			},
		},
	}
</script>

<style scoped>
	.wn-button {
		cursor: pointer;
	}
</style>
