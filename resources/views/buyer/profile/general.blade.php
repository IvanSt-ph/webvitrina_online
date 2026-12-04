@extends('buyer.profile')

@section('profile_content')
@php
    $user = Auth::user();
    $fields = session('updated_fields', []);
    $initial = mb_strtoupper(mb_substr(trim($user->name) ?: 'U', 0, 1));
    $contactsVerified = $user->hasVerifiedEmail() && $user->hasVerifiedPhone();
    $verifiedContactCount = (int) $user->hasVerifiedEmail() + (int) $user->hasVerifiedPhone();
@endphp

<div class="w-full">
    <div class="grid min-w-0 grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(280px,0.3fr)_minmax(0,0.7fr)] xl:grid-cols-[minmax(340px,380px)_minmax(0,1fr)] xl:gap-6">
    <aside class="min-w-0 space-y-4">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <div x-data="buyerAvatarCropper()" class="flex min-w-0 flex-col items-center text-center">
            <div class="relative h-28 w-28 shrink-0">
                <div class="relative flex h-full w-full items-center justify-center overflow-hidden rounded-full bg-indigo-600 text-2xl font-semibold text-white">
                @if($user->avatar)
                    <img x-ref="avatar" data-image-candidates="{{ json_encode($user->avatar_candidates ?? []) }}" data-image-fallback="{{ asset('images/avatar-placeholder.svg') }}"
                         src="{{ $user->avatar_url }}" alt="Аватар {{ $user->name }}" class="absolute inset-0 h-full w-full rounded-full object-cover" loading="lazy" decoding="async">
                @else
                    <span aria-hidden="true">{{ $initial }}</span>
                @endif
                </div>
            </div>
            <label for="buyer-avatar-file" class="mt-4 inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white transition hover:bg-indigo-700 focus-within:ring-2 focus-within:ring-indigo-500 focus-within:ring-offset-2">
                <i class="ri-camera-line" aria-hidden="true"></i><span>Изменить фотографию</span>
            </label>
            <input id="buyer-avatar-file" x-ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="openCropper($event)">
            <x-input-error :messages="$errors->get('avatar')" class="mt-2 w-full text-sm" />

            <div x-cloak x-show="showCropper" x-transition.opacity class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-3 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="buyer-avatar-dialog-title" @keydown.escape.window="closeCropper()">
                <div class="flex max-h-[min(92dvh,52rem)] w-full max-w-xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" @click.outside="closeCropper()">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-5">
                        <h2 id="buyer-avatar-dialog-title" class="text-base font-semibold text-slate-900">Обрезка фотографии</h2>
                        <button type="button" @click="closeCropper()" class="flex h-10 w-10 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600" aria-label="Закрыть"><i class="ri-close-line text-xl" aria-hidden="true"></i></button>
                    </div>
                    <div class="min-h-0 flex-1 overflow-hidden bg-slate-100 p-3 sm:p-5">
                        <img x-ref="cropImage" :src="imageToCrop" alt="Предварительный просмотр фотографии" class="mx-auto block max-h-[58dvh] max-w-full">
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 p-3 sm:p-4">
                        <div class="flex gap-2" aria-label="Масштаб фотографии">
                            <button type="button" @click="cropper && cropper.zoom(-0.1)" class="flex h-11 w-11 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600" aria-label="Уменьшить масштаб"><i class="ri-zoom-out-line" aria-hidden="true"></i></button>
                            <button type="button" @click="cropper && cropper.zoom(0.1)" class="flex h-11 w-11 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600" aria-label="Увеличить масштаб"><i class="ri-zoom-in-line" aria-hidden="true"></i></button>
                        </div>
                        <div class="flex flex-wrap justify-end gap-2">
                            <button type="button" @click="closeCropper()" class="min-h-11 rounded-lg border border-slate-300 px-4 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600">Отмена</button>
                            <button type="button" @click="saveCrop()" :disabled="saving" class="min-h-11 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white hover:bg-indigo-700 disabled:cursor-wait disabled:opacity-60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"><span x-text="saving ? 'Сохраняем…' : 'Применить фото'"></span></button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="mt-4 min-w-0 w-full">
            <h2 class="break-words text-xl font-semibold tracking-tight text-slate-900">{{ $user->name }}</h2>
            <p class="mt-1 text-sm text-slate-600">Личный аккаунт WebVitrina</p>
            <p class="mt-2 text-xs leading-5 text-slate-500">JPG, PNG или WebP · до 8 МБ и 16 мегапикселей</p>
        </div>
        <div class="mt-5 border-t border-slate-200 pt-4">
            <div class="flex items-center gap-2.5">
                <i class="{{ $contactsVerified ? 'ri-checkbox-circle-fill text-emerald-600' : 'ri-information-line text-amber-600' }} text-lg" aria-hidden="true"></i>
                <p class="text-sm font-semibold {{ $contactsVerified ? 'text-emerald-700' : 'text-slate-800' }}">
                    {{ $contactsVerified ? 'Контакты подтверждены' : "Подтверждено {$verifiedContactCount} из 2 контактов" }}
                </p>
            </div>
            @unless($contactsVerified)
                <p class="mt-1.5 text-sm leading-5 text-slate-600">Подтвердите email и телефон в разделе «Контактные данные».</p>
            @endunless
            <p class="mt-4 text-sm text-slate-500">На WebVitrina с {{ $user->created_at?->format('d.m.Y') ?? '—' }}</p>
        </div>
    </section>
    </aside>

    <div class="min-w-0 space-y-5">
    @if($fields)
        <div class="flex flex-wrap gap-x-5 gap-y-2 text-base text-emerald-700" role="status">
            @foreach(['name' => 'Имя сохранено', 'email' => 'Email изменён', 'phone' => 'Телефон изменён', 'avatar' => 'Фото профиля изменено'] as $field => $message)
                @if(in_array($field, $fields, true))<span class="inline-flex items-center gap-1.5"><i class="ri-checkbox-circle-fill" aria-hidden="true"></i>{{ $message }}</span>@endif
            @endforeach
        </div>
    @endif
    @if(session('status') === 'verification-link-sent')
        <p class="text-base text-indigo-700" role="status">Письмо для подтверждения email отправлено.</p>
    @endif

    <section aria-labelledby="buyer-personal-heading" class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <div class="mb-4">
            <h3 id="buyer-personal-heading" class="text-lg font-semibold text-slate-900">Личная информация</h3>
            <p class="mt-1.5 text-sm text-slate-600">Имя, которое будут видеть продавцы и покупатели.</p>
        </div>
        <form method="POST" action="{{ route('buyer.profile.update') }}" class="flex min-w-0 max-w-2xl flex-col gap-3 sm:flex-row sm:items-end" aria-busy="false" data-profile-save-form>
            @csrf @method('PATCH')
            <input type="hidden" name="profile_section" value="personal">
            <div class="min-w-0 flex-1">
                <label for="profile-name" class="mb-1.5 block text-sm font-medium text-slate-700">Имя пользователя</label>
                <input id="profile-name" type="text" name="name" value="{{ old('name', $user->name) }}" autocomplete="name" required maxlength="255" class="h-11 w-full rounded-lg border-slate-300 px-4 text-sm text-slate-900 shadow-none focus:border-indigo-600 focus:ring-indigo-600">
                <x-input-error :messages="$errors->get('name')" class="mt-1.5 text-sm" />
                <x-input-error :messages="$errors->get('user')" class="mt-1.5 text-sm" />
            </div>
            <x-action-button type="submit" class="min-h-11 w-full shrink-0 sm:w-auto"><i class="ri-save-line" aria-hidden="true"></i>Сохранить изменения</x-action-button>
        </form>
    </section>

    <section aria-labelledby="buyer-contacts-heading" class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <div class="mb-2">
            <h3 id="buyer-contacts-heading" class="text-lg font-semibold text-slate-900">Контактные данные</h3>
        </div>
        <div class="divide-y divide-slate-200">
            <div class="grid min-w-0 gap-3 py-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600"><i class="ri-mail-line text-lg" aria-hidden="true"></i></span>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-800">Электронная почта</p>
                        <p class="mt-0.5 break-all text-sm text-slate-700">{{ $user->email }}</p>
                        <p class="mt-1 inline-flex items-center gap-1.5 text-sm {{ $user->hasVerifiedEmail() ? 'text-emerald-700' : 'text-amber-800' }}" role="status">
                            <i class="{{ $user->hasVerifiedEmail() ? 'ri-checkbox-circle-fill' : 'ri-time-line' }}" aria-hidden="true"></i>{{ $user->hasVerifiedEmail() ? 'Подтверждён' : 'Требуется подтверждение' }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2 pl-8 sm:pl-0">
                    @if(!$user->hasVerifiedEmail())
                        <form method="POST" action="{{ route('verification.send') }}">@csrf
                        <button type="submit" class="min-h-10 rounded-lg px-3 text-sm font-medium text-indigo-700 hover:bg-indigo-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600">Подтвердить email</button>
                        </form>
                    @endif
                    <details class="group w-full max-w-xl" @if($errors->has('email') || $errors->has('current_password')) open @endif>
                        <summary class="flex min-h-10 cursor-pointer list-none items-center rounded-lg px-3 text-sm font-medium text-indigo-700 hover:bg-indigo-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600 [&::-webkit-details-marker]:hidden">Изменить</summary>
                        <form method="POST" action="{{ route('buyer.profile.update') }}" class="mt-3 w-full space-y-3 rounded-lg bg-slate-50 p-3 sm:p-4" data-profile-save-form>
                            @csrf @method('PATCH')
                            <input type="hidden" name="profile_section" value="email">
                            <div>
                                <label for="profile-email" class="mb-1.5 block text-sm font-medium text-slate-700">Новый email</label>
                                <input id="profile-email" type="email" name="email" value="{{ old('email', $user->email) }}" autocomplete="email" required maxlength="255" class="h-11 w-full min-w-0 rounded-lg border-slate-300 px-3 text-sm focus:border-indigo-600 focus:ring-indigo-600">
                                <x-input-error :messages="$errors->get('email')" class="mt-1.5 text-sm" />
                            </div>
                            @if($user->hasLocalPassword())
                                <div>
                                    <label for="current-password" class="mb-1.5 block text-sm font-medium text-slate-700">Текущий пароль <span class="font-normal text-slate-500">(для изменения email)</span></label>
                                    <input id="current-password" type="password" name="current_password" autocomplete="current-password" class="h-11 w-full min-w-0 rounded-lg border-slate-300 px-3 text-sm focus:border-indigo-600 focus:ring-indigo-600">
                                    <x-input-error :messages="$errors->get('current_password')" class="mt-1.5 text-sm" />
                                </div>
                            @else
                                <p class="text-sm text-amber-800">Чтобы изменить email, сначала <a href="{{ route('buyer.profile.security') }}" class="font-medium underline underline-offset-2">установите пароль</a>.</p>
                            @endif
                            <x-action-button
                                type="submit"
                                class="min-h-11 w-full sm:w-auto"
                                :disabled="!$user->hasLocalPassword()"
                            >
                                <i class="ri-save-line" aria-hidden="true"></i>
                                Сохранить email
                            </x-action-button>
                        </form>
                    </details>
                </div>
            </div>

            @include('profile.partials.telegram-phone-verification')
        </div>
        <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3" role="status">
            @if($contactsVerified)
                <p class="inline-flex items-center gap-2 text-sm font-medium text-emerald-700"><i class="ri-checkbox-circle-fill" aria-hidden="true"></i>Контактные данные подтверждены. Вы можете оформлять заказы.</p>
            @else
                <p class="text-sm font-medium text-slate-800">Для оформления заказов:</p>
                <ul class="mt-1 space-y-1 text-sm text-slate-600">
                    @unless($user->hasVerifiedEmail())<li>Подтвердите email по ссылке из письма.</li>@endunless
                    @unless($user->phone)<li>Добавьте номер телефона.</li>@elseif(!$user->hasVerifiedPhone())<li>Подтвердите телефон через Telegram.</li>@endunless
                </ul>
            @endif
        </div>
    </section>
    </div>
    </div>
</div>

<style>.iti{width:100%}.iti input{width:100%}[x-cloak]{display:none!important}</style>
<script>
window.buyerAvatarCropper = () => ({
    cropper: null, imageToCrop: '', showCropper: false, saving: false,
    async openCropper(event) {
        const file = event.target.files?.[0];
        if (!file) return;
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            window.showSiteToast?.('Поддерживаются только изображения JPG, PNG и WebP.', 'error');
            event.target.value = '';
            return;
        }
        let Cropper;
        try { Cropper = await window.loadCropper(); }
        catch { window.showSiteToast?.('Не удалось загрузить редактор изображения. Повторите попытку.', 'error'); event.target.value = ''; return; }
        if (event.target.files?.[0] !== file) return;
        const reader = new FileReader();
        reader.onload = () => {
            this.imageToCrop = reader.result;
            this.showCropper = true;
            this.$nextTick(() => {
                this.cropper?.destroy();
                this.cropper = new Cropper(this.$refs.cropImage, {
                    aspectRatio: 1, viewMode: 1, dragMode: 'move', autoCropArea: 0.9,
                    responsive: true, background: false, movable: true, zoomable: true,
                    zoomOnTouch: true, checkOrientation: true,
                });
            });
        };
        reader.onerror = () => window.showSiteToast?.('Не удалось прочитать изображение.', 'error');
        reader.readAsDataURL(file);
    },
    closeCropper() {
        if (this.saving) return;
        this.showCropper = false;
        this.cropper?.destroy(); this.cropper = null;
        this.imageToCrop = '';
        if (this.$refs.fileInput) this.$refs.fileInput.value = '';
    },
    async saveCrop() {
        if (!this.cropper || this.saving) return;
        this.saving = true;
        try {
            const canvas = this.cropper.getCroppedCanvas({width: 400, height: 400, imageSmoothingEnabled: true, imageSmoothingQuality: 'high'});
            if (!canvas) throw new Error('Не удалось подготовить изображение.');
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.92));
            if (!blob) throw new Error('Не удалось подготовить изображение.');
            const data = new FormData();
            data.append('avatar', blob, 'avatar.jpg'); data.append('profile_section', 'personal');
            data.append('_token', @json(csrf_token())); data.append('_method', 'PATCH');
            const response = await fetch(@json(route('buyer.profile.update')), {method: 'POST', body: data, headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}});
            if (!response.ok) {
                let result = {};
                try { result = await response.json(); } catch (_) {}
                throw new Error(result.errors?.avatar?.[0] || result.message || 'Не удалось сохранить фотографию.');
            }
            window.showSiteToast?.('Фотография профиля обновлена.', 'success');
            this.showCropper = false;
            this.cropper?.destroy(); this.cropper = null;
            window.location.reload();
        } catch (error) {
            window.showSiteToast?.(error.message || 'Не удалось сохранить фотографию.', 'error');
            this.saving = false;
        }
    },
});

document.addEventListener('submit', event => {
    const form = event.target.closest('[data-profile-save-form]');
    if (!form || form.dataset.submitting === 'true') { if (form) event.preventDefault(); return; }
    form.dataset.submitting = 'true'; form.setAttribute('aria-busy', 'true');
    const button = form.querySelector('button[type="submit"]');
    if (button) {
        button.disabled = true; button.setAttribute('aria-disabled', 'true');
        const label = button.querySelector('span.relative.z-10');
        if (label) label.textContent = 'Сохраняем…';
    }
});
</script>
@endsection
