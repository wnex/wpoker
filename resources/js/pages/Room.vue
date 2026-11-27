<template>
	<div class="row">
		<div class="col-md-4 order-md-2 mb-4" style="position: inherit;">
			<users-list :socket="socket" :users="users" :room="room" :average="average" :summary="summary"></users-list>

			<chat :socket="socket" :room="room"></chat>
		</div>
		<div class="col-md-8 order-md-1">
			<div class="room-header d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
				<h4 class="room-title mb-0">{{ room.name }}</h4>

				<!-- значков ровно столько, сколько нужно: имя и пароль живут в настройках -->
				<div class="room-actions d-inline-flex flex-wrap align-items-center gap-2">
					<span v-if="room.name !== '' && !room.isOwner" class="badge bg-secondary-subtle text-secondary-emphasis fs-6 px-3 py-2" :title="$t('settings.password_state')">
						<i class="fa" :class="{'fa-unlock': !room.hasPassword, 'fa-lock': room.hasPassword}" aria-hidden="true"></i>
					</span>
					<span v-if="room.name !== ''" class="badge bg-secondary-subtle text-secondary-emphasis fs-6 px-3 py-2" role="button" data-bs-toggle="modal" data-bs-target="#statsModal" @click="loadStats" :title="$t('stats.open')">
						<i class="fa fa-fw fa-bar-chart" aria-hidden="true"></i>
					</span>
					<span v-if="room.name !== ''" class="badge bg-secondary-subtle text-secondary-emphasis fs-6 px-3 py-2" role="button" data-bs-toggle="modal" data-bs-target="#qrcodeModal" :title="$t('room.share')">
						<i class="fa fa-fw fa-share" aria-hidden="true"></i>
					</span>
					<span v-if="room.name !== '' && room.isOwner" class="badge bg-secondary-subtle text-secondary-emphasis fs-6 px-3 py-2" role="button" data-bs-toggle="modal" data-bs-target="#settingsModal" :title="$t('settings.room')">
						<i class="fa fa-fw fa-cog" aria-hidden="true"></i>
					</span>
					<span v-show="room.name !== ''" class="badge bg-secondary-subtle text-secondary-emphasis fs-6 px-3 py-2"><stopwatch :clock="clock"></stopwatch></span>
				</div>



					<!-- Modal -->
					<div class="modal fade" id="qrcodeModal" tabindex="-1" aria-labelledby="qrcodeModalLabel" aria-hidden="true">
						<div class="modal-dialog">
							<div class="modal-content">
								<div class="modal-header">
									<h1 class="modal-title fs-5" id="qrcodeModalLabel">{{ $t('room.share') }}</h1>
									<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
								</div>
								<div class="modal-body" style="text-align: center;">
									<qrcode-vue :value="fullPageUrl" :size="300" level="H" />
									<a :href="fullPageUrl">{{ fullPageUrl }}</a>
								</div>
								<div class="modal-footer">
									<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ $t('room.close') }}</button>
								</div>
							</div>
						</div>
					</div>
			</div>

			<cards ref="cards" :socket="socket" :canVote="canVote" :room="room" :users="users" :summary="summary"></cards>

			<transition name="fade">
				<div v-if="room.isOwner" class="d-flex flex-wrap gap-2 mb-3">
					<button v-if="stage === 0" class="btn btn-primary" @click="startVote">{{ $t('room.start_vote') }}</button>
					<button v-if="stage === 1 || stage === 2" class="btn btn-primary" @click="resetVote">{{ $t('room.reset') }}</button>
					<button v-if="canSkipButton" class="btn btn-primary" @click="skipVote">{{ $t('room.skip') }}</button>
					<button v-if="canReVoteButton" class="btn btn-primary" @click="revote">{{ $t('room.revote') }}</button>
				</div>
			</transition>

			<transition name="fade">
				<div v-if="room.task" class="row mt-3 mb-3 pt-0">
					<h4 class="d-flex justify-content-between align-items-center mb-3">
						<span>{{ $t('room.current_task') }}</span>
					</h4>

					<div class="mb-2 col-12">
						<vue-markdown
							:html="false"
							:anchorAttributes="anchorAttributes"
							:source="room.task.text"
							class="alert alert-success mb-0 p-2"
						></vue-markdown>
					</div>
				</div>
			</transition>

			<task-list ref="tasksList" :socket="socket" :room="room"></task-list>

			<transition name="fade">
				<div v-if="allRated && statsTotals" class="alert alert-success mt-3">
					<h5 class="mb-2">{{ $t('summary.all_rated', { count: statsTotals.tasks }) }}</h5>
					<ul class="list-inline mb-2 small">
						<li class="list-inline-item me-3">{{ $t('summary.total_time') }}: <strong :title="statsTotals.incomplete_timing ? $t('stats.clock_partial') : null">{{ humanTime(statsTotals.total_seconds, statsTotals.incomplete_timing > 0) }}</strong></li>
						<li class="list-inline-item me-3">{{ $t('summary.unanimous') }}: <strong>{{ statsTotals.unanimous_percent === null ? '—' : statsTotals.unanimous_percent + '%' }}</strong></li>
						<li class="list-inline-item">{{ $t('summary.revoted') }}: <strong>{{ statsTotals.revoted }}</strong></li>
					</ul>
					<button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#statsModal" @click="loadStats">{{ $t('summary.open_stats') }}</button>
				</div>
			</transition>
		</div>

		<room-stats ref="stats" :socket="socket" :room="room" :stats="stats"></room-stats>
		<room-settings ref="settings" :socket="socket" :room="room"></room-settings>
	</div>
</template>

<script>
	import Stopwatch from '@/js/components/Stopwatch.vue';
	import Chat from '@/js/components/Chat.vue';
	import TaskList from '@/js/components/TaskList.vue';
	import Cards from '@/js/components/Cards.vue';
	import UsersList from '@/js/components/UsersList.vue';
	import RoomStats from '@/js/components/RoomStats.vue';
	import RoomSettings from '@/js/components/RoomSettings.vue';
	import VueMarkdown from 'vue-markdown';
	import QrcodeVue from 'qrcode.vue'
	import { readUsername } from '@/js/modules/Username.js';

	export default {
		props: ['socket', 'hash'],

		components: {
			Stopwatch,
			Chat,
			TaskList,
			Cards,
			UsersList,
			RoomStats,
			RoomSettings,
			VueMarkdown,
			QrcodeVue,
		},

		data: () => ({
			room: {
				id: null,
				name: '',
				hash: null,
				task: null,
				clientId: null,
				isOwner: false,
				hasPassword: false,
				cardset: null,
				anonymous: false,
				settings: {},
			},
			users: [],
			stage: 0,
			average: null,
			summary: null,
			stats: null,
			statsRequest: 0,
			hasVote: false,
			roomReady: false,
			clock: null,
			soundStart: null,
			soundFinal: null,
			enterCountWrongPassword: 0,
		}),

		created() {
			this.room.hash = this.hash;


			this.soundStart = new Audio('../sounds/all-eyes-on-me.mp3');
			this.soundStart.volume = 0.1;
			this.soundFinal = new Audio('../sounds/rhodesmas.mp3');
			this.soundFinal.volume = 0.1;
		},

		destroyed() {
			this.socket.offOpen(this.enterRoom);
			this.socket.offClose(this.onSocketClosed);
			this.socket.offGroup('room');
		},

		beforeRouteUpdate(to, from, next) {
			this.leaveRoom();
			next();
		},

		beforeRouteLeave(to, from, next) {
			this.leaveRoom();
			next();
		},

		mounted: function() {
			this.socket.group('room');

			this.socket.listener('room.entered.user', (data) => {
				if (this.users.some((user) => user.id === data.id)) return;
				this.users.push({
					id: data.id,
					name: data.name,
					isOwner: data.isOwner,
					hasVote: data.hasVote,
					active: true,
				});
			});

			this.socket.listener('room.left.user', (data) => {
				for (var i = 0; i < this.users.length; i++) {
					if (this.users[i].id === data.id) {
						break;
					}
				}

				this.users.splice(i, 1);
			});

			this.socket.listener('room.parameters', (data) => {
				this.room.id = data.id;
				this.room.name = data.name;
				this.room.isOwner = data.isOwner;
				this.room.clientId = data.client_id;
				this.room.task = data.task;
				this.room.hasPassword = data.hasPassword;
				this.room.cardset = data.cardset || {name: 'Default'};
				this.room.anonymous = data.anonymous === true;
				this.room.settings = data.settings || {};
				this.hasVote = data.hasVote;
				this.stage = data.stage;

				this.clock = data.clock || null;
				this.roomReady = true;
				this.$root.setTitle(this.room.name);
				this.setUsers(data.users);
				this.saveVisitHistory();
				this.applySummary(data.summary);
				this.average = this.summary?.average ?? (this.stage === 2 && !this.room.anonymous ? this.getAverage() : null);
				if (this.stage === 2 && this.room.isOwner) {
					this.$refs.cards.startApprove();
				} else {
					this.$refs.cards.stopApprove();
				}
				this.loadStats();
			});

			this.socket.listener('room.update', (data) => {
				this.room.name = data.name;
				this.room.hasPassword = data.hasPassword;
				this.room.cardset = data.cardset || {name: 'Default'};
				this.room.settings = data.settings || this.room.settings;
				this.$root.setTitle(this.room.name);
				this.room.isOwner = data.owner_client_id == this.room.clientId;

				// Изменение овнера
				for (let i = 0; i < this.users.length; i++) {
					const user = this.users[i];
					if (user.id == data.owner_client_id && !user.isOwner) {
						this.users[i].isOwner = true;
						continue;
					}

					if (user.id != data.owner_client_id && user.isOwner) {
						this.users[i].isOwner = false;
						continue;
					}
				}
			});

			this.socket.listener('room.user.changeName', (data) => {
				for (var i = 0; i < this.users.length; i++) {
					if (this.users[i].id === data.id) {
						this.users[i].name = data.name;
						break;
					}
				}

			});

			this.socket.listener('room.user.changeHasVote', (data) => {
				for (var i = 0; i < this.users.length; i++) {
					if (this.users[i].id === data.id) {
						this.users[i].hasVote = data.hasVote;
						break;
					}
				}

				if (data.id === this.room.clientId) {
					this.hasVote = data.hasVote;
				}
			});

			this.socket.listener('room.vote.start', this.applyVoteStart);
			this.socket.listener('room.vote.revote', this.applyVoteStart);

			this.socket.listener('room.vote', (data) => {
				for (var i = 0; i < this.users.length; i++) {
					if (this.users[i].id === data.id) {
						this.$set(this.users[i], 'isVoted', true);
						break;
					}
				}
			});

			this.socket.listener('room.vote.you', (data) => {
				for (var i = 0; i < this.users.length; i++) {
					if (this.users[i].id === data.id) {
						this.$set(this.users[i], 'vote', data.vote);
						this.$set(this.users[i], 'voteView', data.voteView);
						this.$set(this.users[i], 'isVoted', true);
						break;
					}
				}
			});

			this.socket.listener('room.kicked.you', (data) => {
				this.$router.push({name: 'home', query: {kicked: true}});
			});

			this.socket.listener('room.vote.final', (data) => {
				if (this.stage !== 2) {
					this.soundFinal.pause();
					this.soundFinal.currentTime = 0;
					this.soundFinal.play()?.catch(() => {});
				}

				this.stage = 2;
				this.clock = data.clock || null;

				if (data.anonymous !== undefined) {
					this.room.anonymous = data.anonymous === true;
				}

				// A reveal updates votes, not membership or names (which have their own events).
				const votes = new Map(data.users.map((user) => [user.id, user]));
				this.users.forEach((user) => {
					const vote = votes.get(user.id);
					if (vote) this.$set(user, 'isVoted', vote.isVoted);
					this.$set(user, 'vote', this.room.anonymous ? undefined : vote?.vote);
					this.$set(user, 'voteView', this.room.anonymous ? undefined : vote?.voteView);
				});
				this.applySummary(data.summary);

				// агрегат есть всегда; пересчёт на клиенте — запасной путь
				this.average = this.summary?.average ?? (this.room.anonymous ? null : this.getAverage());

				if (this.room.isOwner) {
					this.$refs.cards.startApprove();
				}
			});

			this.socket.listener('room.vote.reset', () => {
				this.clearVotes();
				this.stage = 0;
				this.room.task = null;
				this.clock = null;
				this.loadStats();
			});

			this.socket.listener('room.wait.password', (data) => {
				if (data.wrong) {
					this.enterCountWrongPassword++;
				}

				if (this.enterCountWrongPassword > 2) {
					this.$router.push({name: 'home'});
					return;
				}

				this.$root.setTitle(data.name);

				let password = prompt(this.$t('prompts.room_password_named', { name: data.name }));
				if (password !== null && password.length !== 0) {
					this.socket.send({
						'action': 'room.enter',
						'room': this.hash,
						'name': readUsername(),
						'uid': this.$root.getUser(),
						'password': password,
					});
				} else {
					this.$router.push({name: 'home'});
				}
			});

			this.socket.listener('room.user.disconnected', (data) => {
				for (var i = 0; i < this.users.length; i++) {
					if (this.users[i].id === data.id) {
						this.users[i].active = false;
						break;
					}
				}
			});

			// статистика пересчитывается на сервере, клиент только перезапрашивает
			this.socket.listener('room.task.approve', (data) => {
				this.loadStats();
			});

			this.socket.listener('room.task.remove', (data) => {
				this.loadStats();
			});

			this.socket.listener('room.task.update', ({task}) => {
				if (this.room.task?.id === task.id) this.room.task = task;
				this.loadStats();
			});
			this.socket.endGroup();
			this.socket.onClose(this.onSocketClosed);
			this.socket.onOpen(this.enterRoom);
		},

		methods: {
			onSocketClosed() {
				this.roomReady = false;
				this.clock = null;
			},

			clearVotes() {
				this.applySummary(null);
				this.average = null;
				this.$refs.cards.stopApprove();
				this.users.forEach((user) => {
					this.$set(user, 'vote', undefined);
					this.$set(user, 'voteView', undefined);
					this.$set(user, 'isVoted', false);
				});
			},

			applyVoteStart(data) {
				this.clearVotes();
				this.stage = data.stage;
				this.room.task = data.task;
				this.room.anonymous = data.anonymous === true;
				this.clock = data.clock || null;
				this.soundStart.pause();
				this.soundStart.currentTime = 0;
				this.soundStart.play()?.catch(() => {});
			},

			// агрегат раскрытого раунда (и в анонимном режиме, и в обычном)
			applySummary(summary) {
				this.summary = summary || null;
			},

			loadStats() {
				if (!this.roomReady || !this.socket.isOpen()) return;
				const request = ++this.statsRequest;
				this.socket.request('stats.get', {
					room: this.hash,
				})
					.then((result) => {
						if (request === this.statsRequest) this.stats = result.data;
					});
			},

			humanTime(seconds, partial = false) {
				if (seconds === null || seconds === undefined) {
					return '—';
				}

				let minutes = Math.floor(seconds / 60),
					rest = seconds % 60;

				if (minutes === 0) {
					return (partial ? '≥ ' : '') + rest + ' ' + this.$t('stats.seconds');
				}

				return (partial ? '≥ ' : '') + minutes + ' ' + this.$t('stats.minutes') + (rest > 0 ? ' ' + rest + ' ' + this.$t('stats.seconds') : '');
			},

			enterRoom() {
				if (!this.socket.isOpen()) return;
				this.socket.send({
					'action': 'room.enter',
					'room': this.hash,
					'name': readUsername(),
					'uid': this.$root.getUser(),
					'password': '',
				});
			},

			leaveRoom() {
				if (!this.socket.isOpen()) return;
				this.socket.send({
					'action': 'room.leave',
					'room': this.hash,
				});
			},

			startVote() {
				if (!this.roomReady || !this.socket.isOpen()) return;
				this.socket.send({
					'action': 'room.vote.start',
					'room': this.hash,
				});
			},

			resetVote() {
				if (!this.roomReady || !this.socket.isOpen()) return;
				this.socket.send({
					'action': 'room.vote.reset',
					'room': this.hash,
				});
			},

			skipVote() {
				if (!this.roomReady || !this.socket.isOpen()) return;
				if (confirm(this.$t('confirm.skip_task'))) {
					this.socket.send({
						'action': 'room.task.approve',
						'id': this.room.task.id,
						'point': 0,
						'view': 'skipped',
					});
				}
			},

			revote() {
				if (!this.roomReady || !this.socket.isOpen()) return;
				this.socket.send({
					'action': 'room.vote.revote',
					'room': this.hash,
				});
			},

			getAverage() {
				let amount = 0,
					count = 0;

				for (var i = 0; i < this.users.length; i++) {
					let vote = parseFloat(this.users[i]['vote']);

					// в анонимном режиме у участников нет оценок — тогда среднего нет,
					// а не NaN (раньше это давало «Средняя оценка: NaN» и пустой график)
					if (this.users[i]['hasVote'] && !isNaN(vote) && vote != 0) {
						amount += vote;
						count++;
					}
				}

				if (count === 0) return null;

				return Math.round(amount/count*100) / 100;
			},

			setUsers(users) {
				this.users = users;

				for (var i = 0; i < this.users.length; i++) {
					if (this.users[i].id === this.room.clientId) {
						this.users[i].isSelf = true;
					}
				}
			},

			saveVisitHistory() {
				let visitHistory = [];
				if (localStorage.visitHistory) {
					visitHistory = JSON.parse(localStorage.visitHistory);
				}

				for (var i = 0; i < visitHistory.length; i++) {
					if (visitHistory[i].hash === this.room.hash) {
						visitHistory.splice(i, 1);
						break;
					}
				}

				visitHistory.unshift({name: this.room.name, hash: this.room.hash});
				visitHistory.splice(5);
				localStorage.visitHistory = JSON.stringify(visitHistory);
			},
		},

		computed: {
			canVote() {
				return this.roomReady && this.hasVote && this.stage === 1;
			},
			// все задачи комнаты получили подтверждённую оценку (комната при этом не завершается)
			allRated() {
				if (!this.$refs.tasksList) {
					return false;
				}

				return this.$refs.tasksList.tasks.length > 0 && !this.$refs.tasksList.haveUnratedTasks;
			},

			statsTotals() {
				return this.stats ? this.stats.totals : null;
			},

			canNextButton() {
				return this.stage === 2 && this.$refs.tasksList.haveUnratedTasks && !this.$refs.cards.approve;
			},

			canSkipButton() {
				return !this.canNextButton && this.room.task !== null && (this.stage === 1 || this.stage === 2);
			},

			canReVoteButton() {
				return this.stage === 2 && this.$refs.tasksList.haveUnratedTasks && this.$refs.cards.approve;
			},
			anchorAttributes() {
				return {
					target: 'blank',
					rel: 'nofollow',
				}
			},
			fullPageUrl() {
				return global.location.href;
			}
		},

	}
</script>

<style scoped>
	.room-title {
		/* длинное название переносится внутри своего блока, а не разбрасывает значки */
		flex: 1 1 12rem;
		min-width: 0;
		overflow-wrap: anywhere;
	}

	.room-actions {
		flex: 0 0 auto;
	}

	.fade-enter-active {
		transition: all .5s;
	}
	.fade-leave-active {
		transition: all .5s;
	}
	.fade-enter, .fade-leave-to {
		opacity: 0;
	}
	.wn-button {
		cursor: pointer;
	}
</style>
