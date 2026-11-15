<template>
	<vue-markdown
		:html="true"
		:anchorAttributes="anchorAttributes"
		:source="$t('about.content')"
	></vue-markdown>
</template>

<script>
	import VueMarkdown from 'vue-markdown';

	import Prism from 'prismjs';
	import 'prismjs/themes/prism.css';

	import 'prismjs/components/prism-markup-templating.js';
	import 'prismjs/components/prism-php';
	import 'prismjs/components/prism-bash';

	export default {
		props: ['socket'],

		mounted() {
			this.$root.setTitle();
		},

		components: {
			VueMarkdown,
		},

		computed: {
			anchorAttributes() {
				return {
					target: 'blank',
					rel: 'nofollow',
				}
			},
		},
	}
</script>

<style scope>
	blockquote {
		background: #f9f9f9;
		border-left: 10px solid #ccc;
		margin: 1.5em 10px;
		padding: 1em 10px 0.1em 10px;
		quotes: "\201C""\201D""\2018""\2019";
	}
</style>
