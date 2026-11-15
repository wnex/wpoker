<template>
	<span class="reaction-row">
		<span
			v-for="(count, code) in counts"
			:key="code"
			class="reaction-pill reaction-badge"
			:class="{'reaction-mine': isMine(code)}"
			role="button"
			:title="isMine(code) ? $t('reactions.mine') : $t(reactions[code] ? reactions[code].key : code)"
			@click.stop="toggle(code)"
		><span class="reaction-emoji">{{ emoji(code) }}</span>{{ count }}</span>

		<span class="btn-group" role="group">
			<button
				type="button"
				ref="addButton"
				class="reaction-pill reaction-add"
				data-bs-toggle="dropdown"
				aria-haspopup="true"
				aria-expanded="false"
				:title="$t('reactions.add')"
			><i class="fa fa-plus" aria-hidden="true"></i></button>
			<div class="dropdown-menu">
				<button
					v-for="(reaction, code) in reactions"
					:key="code"
					class="dropdown-item btn-sm"
					type="button"
					@click.stop="toggle(code)"
				>
					{{ reaction.emoji }} {{ $t(reaction.key) }}
					<i v-if="isMine(code)" class="fa fa-check ms-2" aria-hidden="true"></i>
				</button>
			</div>
		</span>
	</span>
</template>

<script>
	import { Dropdown } from 'bootstrap';
	import Reactions from '@/js/modules/Reactions.ts';

	export default {
		props: ['counts', 'mine'],

		data: () => ({
			reactions: Reactions,
		}),

		methods: {
			emoji(code) {
				return this.reactions[code] ? this.reactions[code].emoji : code;
			},

			isMine(code) {
				return (this.mine || []).indexOf(code) !== -1;
			},

			toggle(code) {
				this.$emit('toggle', code);

				// Bootstrap сам меню не закрывает: выбранную реакцию надо подтвердить,
				// а список держать открытым незачем
				this.closeMenu();
			},

			closeMenu() {
				let toggle = this.$refs.addButton;

				if (toggle) {
					Dropdown.getOrCreateInstance(toggle).hide();
				}
			},
		},
	}
</script>

<style scoped>
	.reaction-row {
		display: inline-flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: flex-end;
		gap: .25rem;
	}

	/* одна форма на все элементы: счётчик и кнопка выбора совпадают по высоте */
	.reaction-pill {
		display: inline-flex;
		align-items: center;
		gap: .25em;
		height: 22px;
		padding: 0 8px;
		font-size: .75rem;
		line-height: 1;
		border: 1px solid transparent;
		border-radius: 999px;
		background-color: var(--bs-secondary-bg);
		color: var(--bs-body-color);
	}

	.reaction-badge {
		cursor: pointer;
	}

	.reaction-mine {
		background-color: var(--bs-primary);
		color: #fff;
	}

	.reaction-add {
		background-color: transparent;
		border-style: dashed;
		border-color: var(--bs-border-color);
		color: var(--bs-secondary-color);
		cursor: pointer;
	}

	.reaction-add:hover,
	.reaction-add:focus {
		background-color: var(--bs-secondary-bg);
		color: var(--bs-body-color);
	}

	.reaction-emoji {
		font-size: 1rem;
		line-height: 1;
	}
</style>
