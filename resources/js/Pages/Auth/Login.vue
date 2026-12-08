<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { defineAsyncComponent, ref } from 'vue';
import { usePwaInstall } from '@/Composables/usePwaInstall';

const PwaInstallModal = defineAsyncComponent(() => import('@/Components/Shared/PwaInstallModal.vue'));

defineOptions({ layout: null });

const { installPwa, isInstalled, showGuideModal } = usePwaInstall();

const form = useForm({
    user_id: '',
    password: '',
    remember: true,
});

const showPassword = ref(false);

const submit = () => {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
};
</script>
<template>
  <Head title="Login Portal - Yayasan Li Ulil Albab Karanganyar" />

  <div class="bg-foundation-bg min-h-screen text-foundation-text flex flex-col justify-between antialiased selection:bg-primary/20 selection:text-primary font-sans">
    <!-- Main Container: Centered Institutional Two-Section Container -->
    <main class="flex-grow flex items-center justify-center p-4 sm:p-6 lg:p-10">
      <div class="w-full max-w-5xl bg-foundation-surface rounded-2xl shadow-xl shadow-slate-200/60 border border-foundation-border/70 overflow-hidden flex flex-col md:flex-row min-h-0 md:min-h-[580px]">
        
        <!-- Section Kiri: Judul Portal & Identitas Yayasan -->
        <section class="md:w-5/12 bg-gradient-to-br from-[#005a30] via-[#006837] to-[#044426] text-white p-6 md:p-12 flex flex-col justify-center md:justify-between relative overflow-hidden">
          <!-- Subtle Decorative Background Pattern -->
          <div class="absolute -right-16 -top-16 w-56 h-56 rounded-full bg-white/5 pointer-events-none blur-2xl hidden md:block"></div>
          <div class="absolute -left-12 -bottom-12 w-64 h-64 rounded-full bg-accent-gold/10 pointer-events-none blur-3xl hidden md:block"></div>
          <div class="absolute inset-0 opacity-[0.04] pointer-events-none" style="background-image: radial-gradient(#fff 1px, transparent 1px); background-size: 24px 24px;"></div>

          <!-- Top Header & Logo Identity -->
          <div class="relative z-10">
            <div class="flex items-center gap-3.5 md:mb-8">
              <div class="w-10 h-10 md:w-12 md:h-12 rounded-xl bg-white/10 backdrop-blur border border-white/20 flex items-center justify-center text-accent-gold shadow-inner shrink-0">
                <svg class="w-5 h-5 md:w-6 md:h-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M12 2L2 7v2h20V7L12 2zm-7 9v7H3v2h18v-2h-2v-7h-2v7h-4v-7h-2v7H7v-7H5z" />
                </svg>
              </div>
              <div>
                <span class="text-[10px] md:text-xs uppercase tracking-widest text-emerald-200/80 font-semibold block">Sistem Terpadu</span>
                <h2 class="font-bold text-base md:text-lg leading-tight tracking-tight text-white">Yayasan Li Ulil Albab</h2>
                <span class="hidden md:block text-xs text-emerald-200/90">Karanganyar</span>
              </div>
            </div>

            <!-- Judul Portal & Deskripsi (Disembunyikan sebagian di mobile) -->
            <div class="mt-4 space-y-3 hidden md:block">
              <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-xs text-emerald-100 font-medium font-inter">
                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                Portal Resmi Akademik &amp; SDM
              </div>
              <h1 class="text-3xl lg:text-4xl font-extrabold tracking-tight leading-tight text-white">
                Pusat Data <br>
                <span class="text-accent-gold font-normal italic">Terintegrasi</span>
              </h1>
              <p class="text-sm font-inter text-emerald-100/80 leading-relaxed pt-2">
                Gerbang autentikasi terpusat untuk monitoring akademik, pengelolaan data siswa, kepegawaian, dan tata kelola yayasan.
              </p>
            </div>
          </div>

          <!-- Bottom Informational / Trust Badge & PWA Link (Disembunyikan di mobile) -->
          <div class="hidden md:flex flex-col gap-3 relative z-10 pt-6 mt-6 border-t border-white/15">
            <div class="flex items-center gap-3 text-emerald-100/90 text-xs font-inter">
              <svg class="w-[18px] h-[18px] text-accent-gold shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm-2 16l-4-4 1.41-1.41L10 14.17l6.59-6.59L18 9l-8 8z" />
              </svg>
              <span>Enkripsi Institusional 256-bit aman &amp; terverifikasi.</span>
            </div>
            <button
              type="button"
              @click="installPwa"
              class="inline-flex items-center gap-2 text-xs font-semibold text-emerald-100 hover:text-white bg-white/10 hover:bg-white/15 border border-white/20 rounded-xl px-3 py-2 transition-all cursor-pointer w-fit"
            >
              <svg class="w-4 h-4 text-yellow-300 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M17 1H7c-1.1 0-2 .9-2 2v18c0 1.1.9 2 2 2h10c1.1 0 2-.9 2-2V3c0-1.1-.9-2-2-2zm0 18H7V5h10v14zm-5-3l4-4h-3V8h-2v4H8l4 4z" />
              </svg>
              <span>{{ isInstalled ? 'Aplikasi Web Aktif' : 'Install Aplikasi di Perangkat' }}</span>
            </button>
          </div>
        </section>

        <!-- Section Kanan: Form Login -->
        <section class="md:w-7/12 p-8 sm:p-10 lg:p-12 flex flex-col justify-center bg-foundation-surface">
          <div class="max-w-md w-full mx-auto">
            
            <!-- Heading Form -->
            <div class="mb-8">
              <h2 class="text-2xl font-bold text-foundation-text tracking-tight">Masuk ke Portal</h2>
              <p class="text-sm font-inter text-foundation-muted mt-1">
                Silakan pilih peran dan masukkan kredensial akun Anda.
              </p>
            </div>

            <!-- Form Element -->
            <form @submit.prevent="submit" class="space-y-5">
              
              <!-- Input Identitas / NIP / Username -->
              <div>
                <label for="user-id" class="block text-xs font-semibold text-foundation-text uppercase tracking-wider mb-2">
                  Nomor Induk / Username / Email
                </label>
                <div class="relative">
                  <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-foundation-muted">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                      <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z" />
                    </svg>
                  </div>
                  <input v-model="form.user_id" type="text" id="user-id" placeholder="Contoh: 19850312-001 atau username" class="w-full pl-10 pr-4 py-2.5 bg-slate-50 hover:bg-white text-sm font-inter rounded-lg border border-foundation-border focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all placeholder:text-slate-400 text-foundation-text">
                </div>
                <div v-if="form.errors.user_id" class="text-error text-xs mt-1.5 ml-1">{{ form.errors.user_id }}</div>
              </div>

              <!-- Input Password -->
              <div>
                <div class="flex items-center justify-between mb-2">
                  <label for="password" class="block text-xs font-semibold text-foundation-text uppercase tracking-wider">
                    Kata Sandi
                  </label>
                  <a href="#" class="text-xs font-inter font-medium text-primary hover:text-primary-dark transition-colors">
                    Lupa kata sandi?
                  </a>
                </div>
                <div class="relative">
                  <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-foundation-muted">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                      <path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z" />
                    </svg>
                  </div>
                  <input v-model="form.password" :type="showPassword ? 'text' : 'password'" id="password" placeholder="••••••••••••" class="w-full pl-10 pr-11 py-2.5 bg-slate-50 hover:bg-white text-sm font-inter rounded-lg border border-foundation-border focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all placeholder:text-slate-400 text-foundation-text">
                  <button type="button" @click="showPassword = !showPassword" class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-foundation-muted hover:text-foundation-text" :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'">
                    <svg v-if="showPassword" class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                      <path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z" />
                    </svg>
                    <svg v-else class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                      <path d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.16 2.16C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46A11.804 11.804 0 001 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78l3.15 3.15.02-.16c0-1.66-1.34-3-3-3l-.17.01z" />
                    </svg>
                  </button>
                </div>
                <div v-if="form.errors.password" class="text-error text-xs mt-1.5 ml-1">{{ form.errors.password }}</div>
              </div>

              <!-- Remember Me & Fast Session Checkbox -->
              <div class="flex items-center justify-between pt-1">
                <label class="flex items-center gap-2.5 cursor-pointer">
                  <input v-model="form.remember" type="checkbox" id="remember" class="w-4 h-4 rounded border-slate-300 text-primary focus:ring-primary/30 focus:ring-offset-0 cursor-pointer">
                  <span class="text-xs font-inter text-foundation-muted select-none">Ingat perangkat ini selama 30 hari</span>
                </label>
              </div>

              <!-- CTA Button -->
              <div class="pt-2">
                <button type="submit" :disabled="form.processing" class="w-full flex items-center justify-center gap-2 py-3 px-5 rounded-lg bg-primary hover:bg-[#00552d] active:scale-[0.99] text-white font-semibold text-sm shadow-md shadow-primary/20 transition-all cursor-pointer disabled:opacity-70 disabled:cursor-not-allowed">
                  <span class="" v-if="!form.processing">Masuk ke Portal</span>
                  <span class="" v-else>Memproses...</span>
                  <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M12 4l-1.41 1.41L16.17 11H4v2h12.17l-5.58 5.59L12 20l8-8-8-8z" />
                  </svg>
                </button>
              </div>

            </form>

            <!-- Tombol Pasang Aplikasi (PWA) di Halaman Login -->
            <div class="mt-5 pt-4 border-t border-slate-100">
              <button
                type="button"
                @click="installPwa"
                class="w-full flex items-center justify-between gap-3 p-3 rounded-xl bg-emerald-50/70 hover:bg-emerald-100/80 border border-emerald-200/80 text-emerald-950 transition-all cursor-pointer group active:scale-[0.99]"
              >
                <div class="flex items-center gap-2.5">
                  <div class="w-8 h-8 rounded-lg bg-emerald-700 text-white flex items-center justify-center shadow-xs shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                      <path d="M17 1H7c-1.1 0-2 .9-2 2v18c0 1.1.9 2 2 2h10c1.1 0 2-.9 2-2V3c0-1.1-.9-2-2-2zm0 18H7V5h10v14zm-5-3l4-4h-3V8h-2v4H8l4 4z" />
                    </svg>
                  </div>
                  <div class="text-left">
                    <p class="text-xs font-bold text-slate-900 group-hover:text-emerald-950 leading-tight">
                      {{ isInstalled ? 'Aplikasi Web Terpasang' : 'Pasang Aplikasi di HP / Laptop' }}
                    </p>
                    <p class="text-[11px] text-slate-500 leading-tight mt-0.5">
                      {{ isInstalled ? 'Aplikasi sudah aktif di perangkat ini' : 'Buka instan dari layar utama tanpa browser' }}
                    </p>
                  </div>
                </div>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-white border border-emerald-200 text-emerald-800 shrink-0 group-hover:bg-emerald-700 group-hover:text-white transition-colors">
                  {{ isInstalled ? 'Status' : 'Install' }}
                </span>
              </button>
            </div>

            <!-- Security note / Footer hint within card -->
            <div class="mt-4 pt-4 border-t border-slate-100 flex items-center justify-between text-xs font-inter text-slate-500">
              <span class="flex items-center gap-1.5">
                <svg class="w-4 h-4 text-emerald-600 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z" />
                </svg>
                Akses Dilindungi RBAC
              </span>
              <a href="#" class="hover:text-primary transition-colors">Bantuan Masuk?</a>
            </div>

          </div>
        </section>

      </div>
    </main>

    <!-- Dialog Panduan & Prompt PWA (Lazy-loaded saat dibutuhkan) -->
    <PwaInstallModal v-if="showGuideModal" />
  </div>
</template>

<style scoped>
.font-inter {
  font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
}
</style>
