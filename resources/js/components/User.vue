<template>
	<li
		class="list-group-item"
		:class="{'d-flex justify-content-between lh-condensed': !changeNameSwitcher, 'disconnected': !user.active, 'list-group-item-secondary': !user.hasVote}"
	>
		<div v-if="!changeNameSwitcher" class="participant-details" :class="{'text-success': user.isVoted}">
			<h6 class="my-0">
				{{ user.name === '' ? $t('users.no_name') : user.name }}
			</h6>
			<small v-if="user.isOwner" class="text-muted">{{ $t('users.owner') }}</small>
			<small v-if="!user.hasVote" class="text-muted">{{ $t('users.spectator') }}</small>
		</div>
		<div v-if="!changeNameSwitcher" class="panel-buttons">
			<div v-if="!room.anonymous && user.hasVote && user.isVoted" class="vote-card text-bg-primary"
				:title="user.voteView ?? $t('users.vote_hidden')">
				<vue-markdown v-if="user.voteView != null" class="vote-card-label" :html="false" :source="String(user.voteView)"></vue-markdown>
				<span v-else class="visually-hidden">{{ $t('users.vote_hidden') }}</span>
			</div>

			<div v-if="user.isSelf || room.isOwner" class="dropstart">
				<button type="button" class="btn participant-menu" :aria-label="$t('users.menu')" data-bs-toggle="dropdown" aria-expanded="false">
					<i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
				</button>
				<div class="dropdown-menu">
					<button v-if="user.isSelf" @click.prevent="changeName" class="dropdown-item btn-sm" type="button">
						<i class="fa fa-fw fa-pencil" aria-hidden="true"></i> {{ $t('users.change_name') }}
					</button>
					<button v-if="room.isOwner && !user.isOwner" @click.prevent="kickOut(user.id)" class="dropdown-item btn-sm" type="button">
						<i class="fa fa-fw fa-sign-out" aria-hidden="true"></i> {{ $t('users.kick') }}
					</button>
					<button v-if="user.isSelf || room.isOwner && !user.isOwner" @click.prevent="toggleUserHasVote(user.id, !user.hasVote)" class="dropdown-item btn-sm" type="button">
						<i class="fa fa-fw" :class="{'fa-toggle-on': !user.hasVote, 'fa-toggle-off': user.hasVote}" aria-hidden="true"></i> {{ $t('users.spectator_mode') }}
					</button>
					<button v-if="!user.isSelf && room.isOwner" @click.prevent="transferTheRoom(user.id)" class="dropdown-item btn-sm" type="button">
						<i class="fa fa-fw fa-arrow-circle-o-right" aria-hidden="true"></i> {{ $t('users.transfer') }}
					</button>
				</div>
			</div>
		</div>

		<form v-if="user.isSelf && changeNameSwitcher" @submit.prevent="saveName">
			<text-error :text="changeNameErrorText"></text-error>
			<div class="input-group">
				<input type="text" v-model="name" class="form-control" :placeholder="$t('home.name_placeholder')">
					<button type="submit" class="btn btn-secondary">{{ $t('home.save') }}</button>
			</div>
		</form>
	</li>
</template>

<script>
	import VueMarkdown from 'vue-markdown';
	import TextError from '@/js/components/TextError.vue';
	import { readUsername, saveUsername } from '@/js/modules/Username.js';

	export default {
		props: ['socket', 'user', 'room'],

		components: {
			VueMarkdown,
			TextError,
		},

		data: () => ({
			name: '',
			changeNameSwitcher: false,
			changeNameErrorText: null,
		}),

		methods: {
			changeName() {
				this.name = readUsername() || this.user.name;
				this.changeNameSwitcher = true;
			},

			saveName() {
				const name = saveUsername(this.name);
				if (name === '') {
					this.changeNameErrorText = this.$t('errors.empty_name');
					return false;
				}

				this.changeNameSwitcher = false;
				if (this.socket.isOpen()) {
					this.socket.send({ action: 'room.user.changeName', room: this.room.hash, name });
				}

				this.changeNameErrorText = null;
			},


			kickOut(client_id) {
				if (confirm(this.$t('confirm.kick_user'))) {
					this.socket.send({
						'action': 'room.user.kick',
						'id': client_id,
						'room': this.room.hash,
					});
				}
			},

			toggleUserHasVote(client_id, value) {
				this.socket.send({
					'action': 'room.user.toggle.hasVote',
					'id': client_id,
					'value': value,
					'room': this.room.hash,
				});
			},

			async transferTheRoom(client_id) {
				if (confirm(this.$t('confirm.transfer_room'))) {
					let data = await this.socket.request('room.update', {
						id: this.room.id,
						owner: this.$root.getUser(),
						owner_client_id: client_id,
					});
				}
			}
		},
	}
</script>

<style scoped>
	.participant-details {
		min-width: 0;
		overflow-wrap: anywhere;
	}

	.panel-buttons {
		display: flex;
		align-items: flex-start;
		justify-content: flex-end;
		gap: .25rem;
		max-width: 60%;
		margin-inline-start: .25rem;
	}

	.participant-menu,
	.vote-card {
		height: 1.625rem;
		min-width: 1.625rem;
		padding: 0 .375rem;
		display: inline-flex;
		align-items: center;
		justify-content: center;
		border-radius: var(--bs-border-radius-sm);
		line-height: 1;
	}

	.participant-menu {
		width: 1.625rem;
		padding: 0;
		color: var(--bs-secondary-color);
	}

	.participant-menu:hover,
	.participant-menu:focus-visible,
	.participant-menu.show {
		color: var(--bs-emphasis-color);
		background-color: var(--bs-secondary-bg);
	}

	.participant-menu:focus-visible {
		/* app.scss suppresses outlines globally; restore keyboard focus here only. */
		outline: 2px solid var(--bs-primary-text-emphasis) !important;
		outline-offset: 1px;
	}

	.vote-card {
		overflow: hidden;
		font-weight: 700;
	}

	.vote-card-label {
		min-width: 0;
		max-height: 100%;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	.vote-card-label >>> p {
		display: inline;
		margin: 0;
	}

	.vote-card-label >>> img {
		max-height: 1.375rem;
		max-width: 100%;
		object-fit: contain;
	}

	.vote-card-label >>> a {
		color: inherit;
	}

	.disconnected {
		opacity: 0.5;
	}
</style>
