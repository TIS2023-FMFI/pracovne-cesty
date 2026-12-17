/** The text in the language of the page: the layout sends the translations, a missing one stays Slovak. */

const translations = JSON.parse(document.getElementById('translations')?.textContent || '{}');

export function t(text, values = {}) {
    return Object.entries(values).reduce((result, [name, value]) => result.replace(`:${name}`, () => value), translations[text] ?? text);
}
