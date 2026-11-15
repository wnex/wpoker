import './bootstrap';
import '../sass/app.scss'; 
import Vue from 'vue';

import Routes from '@/js/routes.js';

import App from '@/js/views/App.vue';

import VueCookies from 'vue-cookies';
Vue.use(VueCookies);

// момент-время ("a few seconds ago") должно идти на языке интерфейса
import moment from 'moment/min/moment-with-locales';
moment.locale(window.locale || 'en');

/*
 * Переводы приходят из resources/lang/<locale>/ui.php через app.blade.php.
 * Использование в шаблонах: {{ $t('tasks.title') }} или {{ $t('users.online', {count: 5}) }}
 */
Vue.prototype.$t = function (key, params) {
	const dictionary = window.translations || {};

	const value = key.split('.').reduce((acc, part) => {
		return acc && acc[part] !== undefined ? acc[part] : undefined;
	}, dictionary);

	if (value === undefined) {
		return key;
	}

	if (!params) {
		return value;
	}

	return Object.keys(params).reduce((text, name) => {
		return text.split(':' + name).join(params[name]);
	}, value);
};

Vue.prototype.$locale = function () {
	return window.locale || 'en';
};

/*
 * Названия наборов карт хранятся в базе как есть ("Default", "Fibonacci Sequence"…),
 * поэтому переводим только то, что показываем, а не сами данные.
 */
const CARD_SET_KEYS = {
	'Default': 'cardsets.default',
	'Alternative': 'cardsets.alternative',
	'Fibonacci Sequence': 'cardsets.fibonacci',
	'Numerical Sequence': 'cardsets.numerical',
	'Yes/No': 'cardsets.yes_no',
	'Custom': 'cardsets.custom',
};

Vue.prototype.$cardset = function (name) {
	return this.$t(CARD_SET_KEYS[name] || name);
};

const app = new Vue({
	render: (h) => h(App),
	router: Routes,

	methods: {
		getUser() {
			return this.$cookies.get('uid');
		},

		setTitle(name = '') {
			if (name !== '') {
				document.title = name+' - '+global.meta.raw.name;
			} else {
				document.title = global.meta.raw.name+' - '+global.meta.raw.tagline;
			}
		},
	}
}).$mount('#app');

export default app;
