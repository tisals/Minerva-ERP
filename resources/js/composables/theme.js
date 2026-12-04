import { ref } from 'vue';

/**
 * Tema claro/oscuro de Nubicta.
 *
 * La clase `dark`/`light` se pone en <html> por un script en linea del
 * <head> (ver resources/views/app.blade.php) antes del primer pintado: si se
 * hiciera desde JS, la pagina apareceria un instante en el tema contrario.
 * Aqui solo se lee esa clase y se cambia.
 */

const STORAGE_KEY = 'nubicta.theme';

const theme = ref(readFromDom());

function readFromDom() {
    if (typeof document === 'undefined') return 'light';

    return document.documentElement.classList.contains('dark') ? 'dark' : 'light';
}

function apply(next) {
    const root = document.documentElement;

    root.classList.remove('dark', 'light');
    root.classList.add(next);

    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', next === 'dark' ? '#020617' : '#ffffff');
}

export function useTheme() {
    function set(next) {
        if (next !== 'dark' && next !== 'light') return;
        theme.value = next;
        apply(next);
        try {
            localStorage.setItem(STORAGE_KEY, next);
        } catch (e) {
            /* modo privado o sin almacenamiento: el tema dura la sesion */
        }
    }

    function toggle() {
        set(theme.value === 'dark' ? 'light' : 'dark');
    }

    return { theme, set, toggle };
}
