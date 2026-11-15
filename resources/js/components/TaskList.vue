<template>
	<transition name="fade">
		<div v-if="tasks.length || room.isOwner">
			<h4 class="d-flex justify-content-between align-items-center mb-3">
				<span>{{ $t('tasks.title') }}</span>
				<div>
					<span class="badge bg-secondary-subtle text-secondary-emphasis" :title="$t('tasks.completed')">{{completedTasks}}/{{tasks.length}}</span>
					<span class="badge bg-primary-subtle text-primary-emphasis ms-2" :title="$t('tasks.points')">{{amount}}</span>
				</div>
			</h4>

			<transition name="fade">
				<task-form 
					v-show="room.isOwner && !edit.enabled"
					@submit="add"
					:text="text"
					:placeholder="$t('tasks.add_placeholder')"
					:button="$t('tasks.add')"
				></task-form>
			</transition>

			<task-form 
				v-show="room.isOwner && edit.enabled"
				@submit="editSave"
				:text="edit.text"
				:placeholder="$t('tasks.edit_placeholder')"
				:button="$t('home.save')"
				:isEdit="true"
				ref="editForm"
			></task-form>
				
			<draggable
				v-model="tasks"
				v-bind="dragOptions"
				@start="startDrag"
				@end="endDrag"
				handle=".handle"
			>
				<transition-group
					tag="ul"
					class="list-group mb-3"
					type="transition"
					:name="!drag ? 'flip-list' : null"
				>
					<li
						v-for="task in tasks"
						:key="task.id"
						class="list-group-item d-flex justify-content-between align-items-start lh-condensed task"
						:class="{'list-group-item-secondary': task.story_point_view, 'list-group-item-primary': task.id === (room.task ? room.task.id : 0)}"
					>
						<span class="task-order text-muted">#{{task.order}}</span>

						<div class="task-text">
							<vue-markdown :html="false" :anchorAttributes="anchorAttributes" :source="task.text"></vue-markdown>
						</div>

						<div class="task-side">
							<span class="control text-muted">
								<span v-if="room.isOwner" class="control-owner">
									<i class="fa fa-fw fa-align-justify handle" :title="$t('tasks.sort')"></i>
									<i class="fa fa-fw fa-pencil button-icon" :title="$t('tasks.edit')" @click.stop="editInit(task.id)"></i>
									<i class="fa fa-fw fa-trash-o button-icon" :title="$t('tasks.delete')" @click="remove(task.id)"></i>
								</span>
								<span v-if="task.story_point_view && !room.isOwner" class="story-point" :title="$t('tasks.story_points')">
									<vue-markdown
										class="view"
										:html="false"
										:anchorAttributes="anchorAttributes"
										:source="task.story_point_view"
									></vue-markdown>
								</span>
								<div v-if="task.story_point_view && room.isOwner" class="btn-group" role="group">
									<div class="btn-group" role="group">
										<span class="story-point btn btn-primary dropdown-toggle" :title="$t('tasks.story_points')" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
											<vue-markdown
												class="view"
												:html="false"
												:anchorAttributes="anchorAttributes"
												:source="task.story_point_view"
											></vue-markdown>
										</span>
										<div class="dropdown-menu">
											<button v-for="(card, index) in cards" :key="index" @click="editStoryPoint(task.id, card.point, card.view)" class="dropdown-item btn-sm" type="button">
												<vue-markdown
													class="view"
													:html="false"
													:anchorAttributes="anchorAttributes"
													:source="card.view"
												></vue-markdown>
											</button>
										</div>
									</div>
								</div>
							</span>

							<span class="task-reactions">
								<span v-if="uncertain(task)" class="reaction-mark" :title="$t('tasks.needs_attention')">
									<i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
								</span>
								<task-reactions
									:counts="task.reaction_counts || {}"
									:mine="myReactions[task.id] || []"
									@toggle="toggleReaction(task.id, $event)"
								></task-reactions>
							</span>
						</div>
					</li>
				</transition-group>
			</draggable>
		</div>
	</transition>
</template>

<script>
	import VueMarkdown from 'vue-markdown';
	import Draggable from 'vuedraggable';
	import TaskForm from '@/js/components/TaskForm.vue';
	import TaskReactions from '@/js/components/TaskReactions.vue';
	import CardSets from '@/js/modules/CardSets.ts';

	import Prism from 'prismjs';
	import 'prismjs/themes/prism.css';

	import 'prismjs/components/prism-markup-templating.js';
	import 'prismjs/components/prism-php';
	import 'prismjs/components/prism-bash';
	
	export default {
		props: ['socket', 'room'],

		components: {
			VueMarkdown,
			Draggable,
			TaskForm,
			TaskReactions,
		},

		data: () => ({
			drag: false,
			text: '',
			tasks: [],
			myReactions: {},
			edit: {
				enabled: false,
				text: '',
				id: '',
			},
			textFocused: false,
			cards: [],
			cardsets: {},
		}),

		mounted: function() {
			this.cardsets = CardSets;
			this.socket.group('task');

			this.socket.listener('room.task.add', (data) => {
				this.tasks.push(data.task);
				this.tasksSort();

				this.$nextTick(() => {
					Prism.highlightAll();
				});
			});

			this.socket.listener('room.task.remove', (data) => {
				for (var i = 0; i < this.tasks.length; i++) {
					if (this.tasks[i].id === data.id) {
						this.tasks.splice(i, 1);
						this.save();
						break;
					}
				}
			});

			this.socket.listener('room.task.update', (data) => {
				for (var i = 0; i < this.tasks.length; i++) {
					if (this.tasks[i].id === data.task.id) {
						this.$set(this.tasks, i, data.task);
						this.save();
						break;
					}
				}
			});

			this.socket.listener('room.task.update.all', (data) => {
				this.tasks = data.tasks;
				this.tasksSort();
			});

			this.socket.listener('room.task.approve', (data) => {
				for (var i = 0; i < this.tasks.length; i++) {
					if (this.tasks[i].id === data.id) {
						this.$set(this.tasks[i], 'story_point', data.point);
						this.$set(this.tasks[i], 'story_point_view', data.view);
						this.save();
						break;
					}
				}
				this.$emit('approve', data);
			});

			this.socket.listener('room.task.reactions', (data) => {
				for (var i = 0; i < this.tasks.length; i++) {
					if (this.tasks[i].id === data.id) {
						this.$set(this.tasks[i], 'reaction_counts', data.reactions || {});
						this.save();
						break;
					}
				}
			});

			this.socket.listener('room.task.reactions.you', (data) => {
				this.$set(this.myReactions, data.id, data.reactions || []);
				this.saveReactions();
			});

			this.socket.endGroup();
		},

		destroyed() {
			this.socket.offGroup('task');
		},

		methods: {
			init() {
				if (localStorage['tasks-'+this.room.hash]) {
					this.tasks = JSON.parse(localStorage['tasks-'+this.room.hash]);
				}

				if (localStorage['reactions-'+this.room.hash]) {
					this.myReactions = JSON.parse(localStorage['reactions-'+this.room.hash]);
				}

				let promise = this.socket.request('task.get', {
					room: this.room.hash,
				})
					.then((result) => {
						this.tasks = result.data;
						this.tasksSort();
						this.collectMyReactions();
					});
			},

			// свои реакции: приходят только этому клиенту (task.get → my_reactions)
			collectMyReactions() {
				for (var i = 0; i < this.tasks.length; i++) {
					if (this.tasks[i].my_reactions !== undefined) {
						this.$set(this.myReactions, this.tasks[i].id, this.tasks[i].my_reactions);
					}
				}

				this.saveReactions();
			},

			saveReactions() {
				localStorage['reactions-'+this.room.hash] = JSON.stringify(this.myReactions);
			},

			toggleReaction(id, code) {
				this.socket.send({
					'action': 'room.reaction.toggle',
					'room': this.room.hash,
					'id': id,
					'view': code,
				});
			},

			// несколько отметок «непонятно»/«риск» — задача требует внимания
			uncertain(task) {
				let counts = task.reaction_counts || {};

				return (counts.think || 0) + (counts.risk || 0) >= 2;
			},

			startDrag() {
				this.drag = true;
				// пока тянем задачу, текст под курсором не должен выделяться
				document.body.classList.add('dragging');
			},

			endDrag() {
				this.drag = false;
				document.body.classList.remove('dragging');

				for (var i = 0; i < this.tasks.length; i++) {
					let item = this.tasks[i];
					item.order = i + 1;
					this.$set(this.tasks, i, item);
				}

				this.saveInServer();
				this.save();
			},

			add(data) {
				this.text = data.text;

				if (this.text === '') {
					return false;
				}

				let promise = this.socket.request('task.create', {
					text: this.text,
					user: this.$root.getUser(),
					room: this.room.hash,
				})
					.then((result) => {
						this.text = '';
					});
			},

			remove(id) {
				if (confirm(this.$t('confirm.remove_task'))) {
					let promise = this.socket.request('task.delete', {
						id: id,
						user: this.$root.getUser(),
					})
						.then((result) => {
							for (var i = 0; i < this.tasks.length; i++) {
								if (this.tasks[i].id === id) {
									this.tasks.splice(i, 1);
									this.save();
									break;
								}
							}
						});
				}
			},

			editInit(id) {
				for (var i = 0; i < this.tasks.length; i++) {
					if (this.tasks[i].id === id) {
						this.edit.enabled = true;
						this.edit.id = this.tasks[i].id;
						this.edit.text = this.tasks[i].text;
						this.$nextTick(() => {
							this.$refs.editForm.focus();
						});
						break;
					}
				}
			},

			editSave(data) {
				this.edit.text = data.text;

				let promise = this.socket.request('task.update', {
					id: this.edit.id,
					text: this.edit.text,
					user: this.$root.getUser(),
				})
					.then((result) => {
						this.edit.enabled = false;
						this.edit.text = '';
						this.edit.id = '';
					});
			},

			editStoryPoint(id, story_point, story_point_view) {
				let promise = this.socket.request('task.update', {
					id: id,
					story_point: story_point,
					story_point_view: story_point_view,
					user: this.$root.getUser(),
				});
			},

			save() {
				localStorage['tasks-'+this.room.hash] = JSON.stringify(this.tasks);
			},

			saveInServer() {
				this.socket.send({
					action: 'room.task.update.all',
					room: this.room.hash,
					tasks: this.tasks,
					owner: this.$root.getUser(),
				});
			},

			tasksSort() {
				this.tasks.sort(function(a, b) { 
					return a.order - b.order;
				});
				this.save();
			},
		},

		computed: {
			dragOptions() {
				return {
					animation: 200,
					group: "description",
					disabled: false,
					ghostClass: "ghost",
					// свой drag вместо нативного HTML5: у нативного не работает
					// автопрокрутка, и задачу нельзя утащить за пределы экрана
					forceFallback: true,
					fallbackOnBody: true,
					fallbackTolerance: 3,
					// автопрокрутка страницы, когда курсор у края окна
					scroll: true,
					scrollSensitivity: 100,
					scrollSpeed: 18,
					bubbleScroll: true,
				};
			},

			anchorAttributes() {
				return {
					target: 'blank',
					rel: 'nofollow',
				}
			},

			completedTasks() {
				let count = 0;
				for (var i = 0; i < this.tasks.length; i++) {
					if (this.tasks[i].story_point !== null && this.tasks[i].story_point !== undefined) {
						count++;
					}
				}
				return count;
			},

			haveUnratedTasks() {
				for (var i = 0; i < this.tasks.length; i++) {
					if (this.tasks[i].story_point === null || this.tasks[i].story_point === undefined) {
						return true;
					}
				}

				return false;
			},

			amount() {
				let amount = 0;
				for (var i = 0; i < this.tasks.length; i++) {
					if (this.tasks[i].story_point !== null && this.tasks[i].story_point !== undefined) {
						amount += parseFloat(this.tasks[i].story_point);
					}
				}
				return amount;
			},
		},

		watch: {
			'room.id'() {
				if (this.room.id !== undefined && this.room.id !== null) {
					this.init();
				}
			},
			'room.cardset'(n, o) {
				if (n.name !== undefined) {
					if (n.name === 'Custom') {
						this.cards = n.cards;
					} else {
						for (let name in this.cardsets) {
							if (name === n.name) {
								this.cards = this.cardsets[name];
								break;
							}
						}
					}
				} else {
					this.cards = this.cardsets.Default;
				}
			},
		},
	}
</script>

<style scoped>
	.button {
		margin-top: 35px;
	}
	.flip-list-move {
		transition: transform 0.5s;
	}
	.no-move {
		transition: transform 0s;
	}
	.ghost {
		opacity: 0.5;
		background: #c8ebfb;
	}
	.handle {
		cursor: move;
	}
	.button-icon {
		cursor: pointer;
	}
	.task {
		padding: 10px;
		gap: .5rem;
	}
	.task-order {
		flex: 0 0 auto;
		line-height: 1.5;
	}
	.task-text {
		flex: 1 1 auto;
		min-width: 0;
	}
	/* последний абзац markdown не добавляет лишнюю высоту строке */
	.task-text >>> p:last-of-type {
		margin-bottom: 0;
	}
	/* правая колонка: управление задачей сверху, реакции под ним */
	.task-side {
		display: flex;
		flex-direction: column;
		align-items: flex-end;
		gap: .25rem;
		flex: 0 0 auto;
		margin-left: auto;
	}
	.control {
		display: inline-flex;
		align-items: center;
		gap: .25rem;
		position: static;
	}
	.task-reactions {
		display: inline-flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: flex-end;
		gap: .25rem;
	}
	/* индикатор «нужно внимание» — та же форма, что у реакций */
	.reaction-mark {
		display: inline-flex;
		align-items: center;
		height: 22px;
		padding: 0 8px;
		font-size: .75rem;
		line-height: 1;
		border-radius: 999px;
		background-color: var(--bs-warning-bg-subtle);
		color: var(--bs-warning-text-emphasis);
	}
	.task-complite {
		background-color: #eef6ff;
	}
	.task-active {
		background-color: #bbdbff;
	}
	.story-point {
		padding: 1px 6px;
		background-color: #007bff;
		color: #fff;
		border-radius: 3px;
	}
	.story-point div {
		display: inline-block;
	}
	.task .control-owner {
		opacity: 0;
		transition: opacity .5s;
	}
	.task:hover .control-owner {
		opacity: 1;
	}

	/* на телефоне правая колонка переносится под текст, чтобы текст не сжимался в столбик */
	@media (max-width: 576px) {
		.task {
			flex-wrap: wrap;
		}
		.task-text {
			min-width: 45%;
		}
	}

	.fade-enter-active {
		transition: all .5s;
	}
	.fade-enter, .fade-leave-to {
		opacity: 0;
	}

	.dropdown-menu {
		min-width: auto;
	}
</style>
