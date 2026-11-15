<template>
	<div class="modal fade" id="settingsModal" tabindex="-1" aria-labelledby="settingsModalLabel" aria-hidden="true">
		<div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="settingsModalLabel">{{ $t('settings.title') }}</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
				</div>
				<div class="modal-body">
					<div class="mb-3">
						<label class="form-label" for="roomSettingsName">{{ $t('settings.name') }}</label>
						<div class="input-group">
							<input
								id="roomSettingsName"
								type="text"
								class="form-control"
								maxlength="50"
								v-model="name"
								:placeholder="$t('settings.name_placeholder')"
							>
							<button type="button" class="btn btn-secondary" :disabled="!canSaveName" @click="saveName">{{ $t('settings.save') }}</button>
						</div>
						<p v-if="nameError" class="text-danger small mb-0">{{ nameError }}</p>
					</div>

					<div class="mb-3">
						<label class="form-label" for="roomSettingsPassword">{{ $t('settings.password') }}</label>
						<div class="input-group">
							<input
								id="roomSettingsPassword"
								type="text"
								class="form-control"
								maxlength="50"
								v-model="password"
								:placeholder="$t('settings.password_placeholder')"
							>
							<button type="button" class="btn btn-secondary" @click="savePassword">{{ $t('settings.save') }}</button>
						</div>
						<p class="text-muted small mb-0">
							{{ room.hasPassword ? $t('settings.password_set') : $t('settings.password_not_set') }}.
							{{ $t('settings.password_hint') }}
						</p>
					</div>

					<hr>

					<div class="form-check form-switch">
						<input
							class="form-check-input"
							type="checkbox"
							role="switch"
							id="roomAnonymousSwitch"
							:checked="anonymous"
							@change="toggle('anonymous', $event.target.checked)"
						>
						<label class="form-check-label" for="roomAnonymousSwitch">{{ $t('settings.anonymous') }}</label>
					</div>
					<p class="text-muted small mb-1">{{ $t('settings.anonymous_hint') }}</p>
					<p v-if="pending" class="text-warning small mb-1">{{ $t('settings.anonymous_pending') }}</p>

					<hr>

					<div class="form-check form-switch">
						<input
							class="form-check-input"
							type="checkbox"
							role="switch"
							id="roomEventsSwitch"
							:checked="events"
							@change="toggle('events', $event.target.checked)"
						>
						<label class="form-check-label" for="roomEventsSwitch">{{ $t('settings.events') }}</label>
					</div>
					<p class="text-muted small mb-0">{{ $t('settings.events_hint') }}</p>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ $t('settings.close') }}</button>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
	export default {
		props: ['socket', 'room'],

		data: () => ({
			name: '',
			password: '',
			nameError: null,
		}),

		mounted() {
			this.name = this.room.name || '';
		},

		watch: {
			// имя приходит рассылкой room.update — держим поле в актуальном состоянии
			'room.name'(value) {
				this.name = value || '';
			},
		},

		computed: {
			settings() {
				return this.room.settings || {};
			},

			anonymous() {
				return this.settings.anonymous === true;
			},

			events() {
				return this.settings.events !== false;
			},

			// запрошенный режим ещё не применён к текущему раунду
			pending() {
				return this.anonymous !== (this.settings.anonymous_active === true);
			},

			canSaveName() {
				return this.room.isOwner === true && this.name.trim() !== '' && this.name.trim() !== this.room.name;
			},
		},

		methods: {
			saveName() {
				if (!this.room.isOwner) {
					return false;
				}

				if (this.name.trim() === '') {
					this.nameError = this.$t('errors.empty_name');
					return false;
				}

				this.nameError = null;

				this.socket.request('room.update', {
					id: this.room.id,
					owner: this.$root.getUser(),
					name: this.name.trim(),
				});
			},

			savePassword() {
				if (!this.room.isOwner) {
					return false;
				}

				this.socket.request('room.update', {
					id: this.room.id,
					owner: this.$root.getUser(),
					password: this.password,
				});

				// поле пароль не хранит: после сохранения видно только состояние «есть/нет»
				this.password = '';
			},
			toggle(key, value) {
				if (!this.room.isOwner) {
					return false;
				}

				let settings = {};
				settings[key] = value;

				this.socket.request('room.update', {
					id: this.room.id,
					owner: this.$root.getUser(),
					settings: settings,
				});
			},
		},
	}
</script>
