const COOKIE = 'username';
const MAX_LENGTH = 150; // connections.name VARCHAR(150)
const LEGACY_KEY = 'name';
const EDGE_SPACE = /^[\p{White_Space}\uFEFF]+|[\p{White_Space}\uFEFF]+$/gu;

function normalize(name) {
	if (typeof name !== 'string') return '';
	const trimmed = Array.from(name.replace(EDGE_SPACE, '')).slice(0, MAX_LENGTH).join('').replace(EDGE_SPACE, '');
	if (['no name', '[no name]', '[без имени]'].includes(trimmed.toLowerCase())) return '';
	return trimmed;
}

export function readUsername() {
	// Read as text: vue-cookies automatically parses JSON-shaped names.
	const value = document.cookie.match(/(?:^|;\s*)username=([^;]*)/)?.[1];
	let saved = '';
	try { saved = normalize(decodeURIComponent(value || '')); } catch (error) {
		if (!(error instanceof URIError)) throw error;
	}
	if (saved !== '') {
		localStorage.removeItem(LEGACY_KEY);
		return saved;
	}
	return saveUsername(localStorage.getItem(LEGACY_KEY));
}

export function saveUsername(value) {
	const name = normalize(value);
	if (name !== '') {
		document.cookie = `${COOKIE}=${encodeURIComponent(name)}; Max-Age=34560000; Path=/; SameSite=Lax`;
		if (document.cookie.match(/(?:^|;\s*)username=([^;]*)/)?.[1] === encodeURIComponent(name)) {
			localStorage.removeItem(LEGACY_KEY);
		}
	}
	return name;
}
