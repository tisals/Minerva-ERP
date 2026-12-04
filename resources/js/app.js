import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import './icons';
import AppLayout from './Layouts/AppLayout.vue';
import AppDialog from './Components/AppDialog.vue';

for (const key of Object.keys(localStorage)) {
    if (key.startsWith('friigo.')) {
        localStorage.setItem(`nubicta.${key.slice(7)}`, localStorage.getItem(key));
        localStorage.removeItem(key);
    }
}

// El nombre de la app lo manda el SERVIDOR: `resources/views/app.blade.php`
// renderiza `<title inertia>{{ config('app.name') }}</title>`. No se usa
// `import.meta.env.VITE_APP_NAME` porque esa variable se hornea en el bundle
// y `.env` esta excluido del contexto de build (`.dockerignore`), asi que
// dentro de la imagen caia siempre en el fallback "Laravel".
// Los scripts `type="module"` son diferidos: el DOM ya esta parseado cuando
// corre este codigo, asi que `<title>` ya existe.
const serverAppName = document.querySelector('title')?.textContent?.trim();
const appName = serverAppName || import.meta.env.VITE_APP_NAME || 'Minerva - ERP';

createInertiaApp({
    title: (title) => {
        return title ? `${title} - ${appName}` : appName;
    },
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.vue', { eager: true });
        const page = pages[`./Pages/${name}.vue`];
        if (!page) {
            throw new Error(`Página no encontrada: ${name}`);
        }
        if (page.default.layout === undefined && !name.startsWith('Auth/')) {
            page.default.layout = AppLayout;
        }
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => [h(App, props), h(AppDialog)] })
            .use(plugin)
            .component('Icon', FontAwesomeIcon)
            .mount(el);
    },
    progress: { color: '#14b8a6' },
});
