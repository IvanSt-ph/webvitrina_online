{{-- resources/views/buyer/profile.blade.php --}}
<x-buyer-layout title="Настройки профиля">
    <div class="min-h-screen bg-[#F7F8FC] text-slate-900">
        <header class="border-b border-[#dadce0] bg-white">
            <div class="flex w-full items-center justify-between gap-5 px-4 py-5 sm:px-6 lg:px-6">
                <div class="min-w-0">
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900 sm:text-[28px]">Настройки профиля</h1>
                    <p class="mt-1 text-sm text-slate-500">Управляйте личными данными и безопасностью аккаунта.</p>
                </div>
                <div class="hidden items-center gap-3 sm:flex">
                    <div class="text-right">
                        <p class="max-w-56 truncate text-sm font-medium text-[#202124]">{{ Auth::user()->name }}</p>
                        <p class="max-w-56 truncate text-xs text-[#5f6368]">{{ Auth::user()->email }}</p>
                    </div>
                    @if(Auth::user()->avatar)
                        <img data-image-candidates="{{ json_encode(Auth::user()->avatar_candidates ?? []) }}" data-image-fallback="{{ asset('images/avatar-placeholder.svg') }}"
                             src="{{ Auth::user()->avatar_url }}" alt="Аватар пользователя" class="h-10 w-10 rounded-full border border-slate-200 object-cover">
                    @else
                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-indigo-600 text-sm font-semibold text-white" aria-label="Аватар {{ Auth::user()->name }}">{{ mb_strtoupper(mb_substr(trim(Auth::user()->name ?? 'U') ?: 'U', 0, 1)) }}</span>
                    @endif
                </div>
            </div>
            <div class="w-full overflow-x-auto px-4 sm:px-6 lg:px-6">
                <nav class="flex min-w-max gap-8" aria-label="Настройки профиля">
                    <a href="{{ route('buyer.profile') }}"
                       class="relative inline-flex min-h-12 items-center px-1 text-sm font-medium transition-colors {{ request()->routeIs('buyer.profile') && !request()->routeIs('buyer.profile.security') ? 'text-indigo-600' : 'text-slate-500 hover:text-slate-900' }}"
                       @if(request()->routeIs('buyer.profile') && !request()->routeIs('buyer.profile.security')) aria-current="page" @endif>
                        Личные данные
                        @if(request()->routeIs('buyer.profile') && !request()->routeIs('buyer.profile.security'))<span class="absolute inset-x-0 bottom-0 h-[3px] rounded-t-full bg-indigo-600"></span>@endif
                    </a>
                    <a href="{{ route('buyer.profile.security') }}"
                       class="relative inline-flex min-h-12 items-center px-1 text-sm font-medium transition-colors {{ request()->routeIs('buyer.profile.security') ? 'text-indigo-600' : 'text-slate-500 hover:text-slate-900' }}"
                       @if(request()->routeIs('buyer.profile.security')) aria-current="page" @endif>
                        Безопасность
                        @if(request()->routeIs('buyer.profile.security'))<span class="absolute inset-x-0 bottom-0 h-[3px] rounded-t-full bg-indigo-600"></span>@endif
                    </a>
                </nav>
            </div>
        </header>
        <main class="w-full px-4 py-6 sm:px-6 sm:py-8 lg:px-6 lg:py-8">
            @yield('profile_content')
        </main>
    </div>
</x-buyer-layout>
