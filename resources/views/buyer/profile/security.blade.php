@extends('buyer.profile')

@section('profile_content')
<div class="w-full space-y-6 sm:space-y-7">
    <section class="border-b border-slate-200 pb-5">
        <h2 class="text-base font-semibold text-slate-900">Безопасность аккаунта</h2>
        <p class="mt-1 text-sm text-slate-500">Измените пароль и сохраните надёжный доступ к аккаунту.</p>
    </section>

    @if(session('status') === 'password-updated')
        <div class="flex items-center gap-3 rounded-2xl border border-[#ceead6] bg-[#e6f4ea] px-4 py-3 text-sm text-[#137333]" role="status"><i class="ri-checkbox-circle-fill text-lg"></i><span>Пароль успешно изменён.</span></div>
    @endif
    @if($errors->updatePassword->any())
        <div class="rounded-2xl border border-[#f4c7c3] bg-[#fce8e6] px-5 py-4 text-sm text-[#c5221f]" role="alert"><ul class="list-inside list-disc space-y-1">@foreach($errors->updatePassword->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('password.update') }}" x-data="{ showCurrent:false, showNew:false, showConfirm:false }" class="w-full overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        @csrf @method('PUT')
        <div class="border-b border-slate-200 px-5 py-4 sm:px-6">
            <h3 class="text-xl font-semibold text-slate-900">Пароль</h3>
            <p class="mt-1.5 text-base text-slate-600">Используйте уникальный пароль, который не применяется на других сайтах</p>
        </div>
        <div class="grid gap-6 p-5 sm:p-6 xl:grid-cols-[minmax(0,1fr)_minmax(18rem,0.55fr)] xl:gap-8">
            <div class="max-w-4xl space-y-6">
                @if(Auth::user()->hasLocalPassword())
                    <div>
                        <label for="security-current" class="mb-2 block text-base font-medium text-slate-700">Текущий пароль</label>
                        <div class="relative">
                            <input id="security-current" :type="showCurrent ? 'text' : 'password'" name="current_password" required autocomplete="current-password" class="h-12 w-full rounded-lg border-slate-300 bg-white px-4 pr-12 text-base shadow-none hover:border-slate-400 focus:border-indigo-600 focus:ring-indigo-600">
                            <button type="button" @click="showCurrent = !showCurrent" class="absolute right-2 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full text-[#5f6368] hover:bg-[#f1f3f4]" aria-label="Показать или скрыть текущий пароль"><i :class="showCurrent ? 'ri-eye-off-line' : 'ri-eye-line'"></i></button>
                        </div>
                    </div>
                @else
                    <div class="rounded-xl border border-indigo-100 bg-indigo-50 px-4 py-3 text-base leading-6 text-indigo-800">Вы входите через Google. Установите пароль, чтобы получить резервный способ входа и подтверждать важные изменения.</div>
                @endif
                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <label for="security-new" class="mb-2 block text-base font-medium text-slate-700">Новый пароль</label>
                        <div class="relative"><input id="security-new" :type="showNew ? 'text' : 'password'" name="password" required autocomplete="new-password" class="h-12 w-full rounded-lg border-slate-300 bg-white px-4 pr-12 text-base shadow-none hover:border-slate-400 focus:border-indigo-600 focus:ring-indigo-600"><button type="button" @click="showNew = !showNew" class="absolute right-2 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600" aria-label="Показать или скрыть новый пароль"><i :class="showNew ? 'ri-eye-off-line' : 'ri-eye-line'"></i></button></div>
                    </div>
                    <div>
                        <label for="security-confirm" class="mb-2 block text-base font-medium text-slate-700">Повторите пароль</label>
                        <div class="relative"><input id="security-confirm" :type="showConfirm ? 'text' : 'password'" name="password_confirmation" required autocomplete="new-password" class="h-12 w-full rounded-lg border-slate-300 bg-white px-4 pr-12 text-base shadow-none hover:border-slate-400 focus:border-indigo-600 focus:ring-indigo-600"><button type="button" @click="showConfirm = !showConfirm" class="absolute right-2 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600" aria-label="Показать или скрыть подтверждение пароля"><i :class="showConfirm ? 'ri-eye-off-line' : 'ri-eye-line'"></i></button></div>
                    </div>
                </div>
            </div>
            <aside class="rounded-xl border border-slate-200 bg-slate-50 p-5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-white text-indigo-600 ring-1 ring-slate-200"><i class="ri-lightbulb-line text-xl"></i></div>
                <h4 class="mt-4 text-base font-semibold text-slate-900">Надёжный пароль</h4>
                <ul class="mt-3 space-y-2 text-base leading-6 text-slate-600">
                    <li class="flex gap-2"><i class="ri-check-line mt-0.5 text-[#137333]"></i><span>Не менее 8 символов</span></li>
                    <li class="flex gap-2"><i class="ri-check-line mt-0.5 text-[#137333]"></i><span>Не используйте имя или email</span></li>
                    <li class="flex gap-2"><i class="ri-check-line mt-0.5 text-[#137333]"></i><span>Не повторяйте пароль с других сайтов</span></li>
                </ul>
            </aside>
        </div>
        <div class="flex justify-end border-t border-slate-200 px-5 py-4 sm:px-6">
            <x-action-button type="submit">
                <i class="ri-lock-password-line" aria-hidden="true"></i>
                {{ Auth::user()->hasLocalPassword() ? 'Сменить пароль' : 'Установить пароль' }}
            </x-action-button>
        </div>
    </form>
</div>
@endsection
