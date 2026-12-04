<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({ email: '', password: '', remember: true });
const showPassword = ref(false);
const loginPhrase = import.meta.env.VITE_LOGIN_PHRASE || 'Toda la operación contable de tu empresa, bajo tu control.';

function submit() {
    form.post('/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head title="Inicio de sesión" />
    <div class="flex min-h-screen">
        <div class="hidden w-1/2 items-center justify-center bg-brand text-[var(--color-brand-ink)] lg:flex">
            <div class="max-w-[460px] px-10">
                <!-- Lockup de marca: isotipo + nombre como texto (asi lo hace
                     Minerva en su Sidebar/Login). El isotopo va sobre una
                     baldosa clara para que el marco teal del logo se lea
                     sobre el panel de acento. -->
                <div class="mb-10 flex items-center gap-4">
                    <div class="flex h-[76px] w-[76px] shrink-0 items-center justify-center brand-tile rounded-2xl p-2.5 shadow-sm">
                        <img src="/brand/minerva-logo.svg" alt="" class="w-full" />
                    </div>
                    <span class="text-[34px] font-extrabold leading-none tracking-tight">Minerva - ERP</span>
                </div>
                <p class="text-[40px] font-extrabold leading-tight">Tu facturación electrónica, contabilidad y nómina</p>
                <p class="mt-4 text-[16px] opacity-90">{{ loginPhrase }}</p>
            </div>
        </div>
        <div class="flex w-full flex-col items-center justify-center bg-canvas lg:w-1/2">
            <div class="mb-6 flex items-center gap-2.5 lg:hidden">
                <div class="flex h-[46px] w-[46px] items-center justify-center brand-tile rounded-xl p-1.5 shadow-sm ring-1 ring-[var(--color-line)]">
                    <img src="/brand/minerva-logo.svg" alt="" class="w-full" />
                </div>
                <span class="text-[22px] font-extrabold leading-none tracking-tight text-[var(--color-brand)]">Minerva - ERP</span>
            </div>
            <form class="s-card w-[390px] max-w-[calc(100vw-24px)] px-[30px] py-[28px] shadow-[0_2px_10px_rgba(0,0,0,.08)]" @submit.prevent="submit">
                <h1 class="text-[22px] font-bold text-[var(--color-ink)]">Inicio de sesión</h1>
                <p class="mb-[22px] mt-1 text-[13px] text-[var(--color-ink)]">Ingresa con tu usuario de la empresa</p>
                <p v-if="$page.props.flash?.success" class="mb-3 rounded-[2px] bg-[var(--color-ok-soft)] px-3 py-2 text-[12px] text-[var(--color-ok)]">{{ $page.props.flash.success }}</p>

                <input
                    v-model="form.email"
                    type="email"
                    autocomplete="username"
                    placeholder="Correo electrónico*"
                    class="s-input h-[34px]"
                    :class="{ 'is-invalid': form.errors.email }"
                    autofocus
                />
                <p v-if="form.errors.email" class="s-error">{{ form.errors.email }}</p>

                <div class="relative mt-[12px]">
                    <input
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        autocomplete="current-password"
                        placeholder="Contraseña*"
                        class="s-input h-[34px] pr-9"
                        :class="{ 'is-invalid': form.errors.password }"
                    />
                    <button type="button" class="absolute right-3 top-[9px] text-primary" @click="showPassword = !showPassword">
                        <Icon :icon="showPassword ? 'eye-slash' : 'eye'" />
                    </button>
                </div>
                <p v-if="form.errors.password" class="s-error">{{ form.errors.password }}</p>

                <div class="mt-[6px] text-right">
                    <Link href="/recuperar-contrasena" class="text-[12px] font-semibold text-primary">¿Olvidaste tu contraseña?</Link>
                </div>

                <button type="submit" class="s-btn s-btn-primary mt-[16px] w-full font-bold" :disabled="form.processing">Continuar</button>
            </form>
        </div>
    </div>
</template>