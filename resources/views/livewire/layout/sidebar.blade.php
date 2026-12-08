<div x-data="{ open: false }"
     @toggle-mobile-menu.window="open = !open"
     @close-mobile-menu.window="open = false"
     class="fixed left-0 top-0 h-screen bg-[var(--surface)] flex flex-col transition-transform duration-300 ease-in-out z-50
            -translate-x-full lg:translate-x-0"
     :class="{ 'translate-x-0': open }"
     style="width: var(--sidebar-width); height: 100dvh;">
    <!-- Logo & Branding -->
    <div class="px-5 border-b flex flex-col justify-center" style="height: var(--topbar-height); border-color: var(--border);">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-lg flex items-center justify-center flex-shrink-0" style="background: linear-gradient(135deg, var(--accent), #6b8dff);">
                <span class="font-extrabold" style="color: #fff; font-size: 18px; line-height: 1; font-family: var(--font);">{{ config('tenant.monogram') }}</span>
            </div>
            <div>
                <div class="text-[15px] font-bold" style="color: var(--text);">{{ config('tenant.name') }}</div>
                <div class="text-[12px]" style="color: var(--text-sub); font-family: var(--mono);">{{ __('Operations Centre') }}</div>
            </div>
        </div>
    </div>

    <!-- Role/Location Badge -->
    <div class="px-4 py-2 border-b border-r border-[var(--border)]" style="background: var(--surface2); border-color: var(--border);">
        @if(auth()->user()->isSuperAdmin())
            <div class="flex items-center space-x-2">
                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded" style="background: var(--amber-dim); color: var(--amber);">{{ __('Support') }}</span>
                <span class="text-xs" style="color: var(--text-sub);">{{ __('Accounts only') }}</span>
            </div>
        @elseif(auth()->user()->isAdmin())
            <div class="flex items-center space-x-2">
                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded" style="background: var(--red-dim); color: var(--red);">{{ __('Admin') }}</span>
                <span class="text-xs" style="color: var(--text-sub);">{{ __('System Access') }}</span>
            </div>
        @elseif(auth()->user()->isOwner())
            <div class="flex items-center space-x-2">
                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded" style="background: var(--accent-glow); color: var(--accent);">{{ __('Owner') }}</span>
                <span class="text-xs" style="color: var(--text-sub);">{{ __('Business Overview') }}</span>
            </div>
        @elseif(auth()->user()->isWarehouseManager())
            <div class="flex items-center space-x-2">
                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded" style="background: var(--green-glow); color: var(--green);">{{ __('Warehouse') }}</span>
                <span class="text-xs truncate" style="color: var(--text);">{{ auth()->user()->location?->name ?? __('Manager') }}</span>
            </div>
        @elseif(auth()->user()->isShopManager())
            <div class="flex items-center space-x-2">
                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded" style="background: rgba(139,92,246,.15); color: #8b5cf6;">{{ __('Shop') }}</span>
                <span class="text-xs truncate" style="color: var(--text);">{{ auth()->user()->location?->name ?? __('Manager') }}</span>
            </div>
        @endif
    </div>

    <!-- Navigation -->
    <nav class="flex-1 overflow-y-auto p-4 space-y-4 border-r border-[var(--border)]" x-data="{
        openLocations: {{ request()->routeIs('owner.warehouses.*') || request()->routeIs('owner.shops.*') ? 'true' : 'false' }},
        openShopOps: {{ request()->routeIs('shop.*') && !request()->routeIs('shop.dashboard') ? 'true' : 'false' }},
        openWarehouseOps: {{ request()->routeIs('warehouse.*') && !request()->routeIs('warehouse.dashboard') ? 'true' : 'false' }},
        openReports: {{ request()->routeIs('*.reports.*') ? 'true' : 'false' }},
        openInventory: {{ (request()->routeIs('*.inventory.*') || request()->routeIs('owner.inventory.receive')) ? 'true' : 'false' }},
        openShopTransfers: {{ request()->routeIs('shop.transfers.*') ? 'true' : 'false' }},
        openWarehouseTransfers: {{ request()->routeIs('warehouse.transfers.*') ? 'true' : 'false' }},
        openFinance: {{ (request()->routeIs('owner.finance.*') || request()->routeIs('owner.credit.*')) ? 'true' : 'false' }},
        openDayClose: {{ request()->routeIs('shop.day-close.*') ? 'true' : 'false' }},
        openMasterData: {{ request()->routeIs('owner.categories.*') || request()->routeIs('owner.expense-categories.*') || request()->routeIs('owner.transporters.*') || request()->routeIs('owner.customers.*') ? 'true' : 'false' }}
    }">
        @if(auth()->user()->isSuperAdmin())
            <div class="space-y-1">
                <a href="{{ route('support.accounts') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('support.accounts') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('support.accounts'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Accounts') }}</span>
                </a>

                <a href="{{ route('support.activity-logs') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('support.activity-logs') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('support.activity-logs'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Activity Logs') }}</span>
                </a>
            </div>
        @elseif(auth()->user()->isAdmin())
            {{-- ADMIN MENU — full system access, unchanged --}}
            <!-- Overview Section -->
            <div>
                <div class="text-[13px] font-semibold text-[var(--text-dim)] uppercase tracking-wider mb-2 px-3">{{ __('Overview') }}</div>
                <div class="space-y-1">
                <a href="{{ route('owner.dashboard') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.dashboard') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.dashboard'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Dashboard') }}</span>
                </a>

                <a href="{{ route('owner.products.index') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.products.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.products.*'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Products') }}</span>
                </a>

                <!-- Locations (Collapsible) -->
                <div>
                    <button @click="openLocations = !openLocations"
                            class="w-full flex items-center justify-between px-3 py-2 rounded-lg transition-all
                                   {{ request()->routeIs('owner.warehouses.*') || request()->routeIs('owner.shops.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        <div class="flex items-center gap-3">
                            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <span class="text-[14px] font-medium">{{ __('Locations') }}</span>
                        </div>
                        <svg class="w-4 h-4 transition-transform" :class="openLocations ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="openLocations" x-collapse class="ml-8 mt-1 space-y-1">
                        <a href="{{ route('owner.warehouses.index') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.warehouses.*') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Warehouses') }}
                        </a>
                        <a href="{{ route('owner.shops.index') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.shops.*') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Shops') }}
                        </a>
                    </div>
                </div>

                <a href="{{ route('owner.boxes.index') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.boxes.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.boxes.*'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('All Boxes') }}</span>
                </a>

                <a href="{{ route('owner.loose-boxes') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.loose-boxes') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.loose-boxes'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5a1.99 1.99 0 011.41.59l7 7a2 2 0 010 2.82l-5 5a2 2 0 01-2.82 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Loose Boxes') }}</span>
                </a>

                <a href="{{ route('owner.returned-items') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.returned-items') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.returned-items'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 15v-1a4 4 0 00-4-4H8m0 0l3 3m-3-3l3-3m9 14V5a2 2 0 00-2-2H6a2 2 0 00-2 2v16l4-2 4 2 4-2 4 2z"/>
                    </svg>
                    <span class="text-[14px] font-medium flex-1">{{ __('Returned Items') }}</span>
                    @if($this->returnedItemsCount > 0)
                        <span class="text-[11px] font-bold px-1.5 py-0.5 rounded-full bg-[var(--amber-dim)] text-[var(--amber)]">{{ $this->returnedItemsCount }}</span>
                    @endif
                </a>

                <a href="{{ route('owner.inventory.receive') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.inventory.receive') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.inventory.receive'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Receive Stock') }}</span>
                </a>

                <!-- Reports (Collapsible) -->
                <div>
                    <button @click="openReports = !openReports"
                            class="w-full flex items-center justify-between px-3 py-2 rounded-lg transition-all
                                   {{ request()->routeIs('owner.reports.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        <div class="flex items-center gap-3">
                            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                            </svg>
                            <span class="text-[14px] font-medium">{{ __('Reports') }}</span>
                        </div>
                        <svg class="w-4 h-4 transition-transform" :class="openReports ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="openReports" x-collapse class="ml-8 mt-1 space-y-1">
                        <a href="{{ route('owner.reports.sales') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.reports.sales') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Sales') }}
                        </a>
                        <a href="{{ route('owner.reports.daily') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.reports.daily') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Daily Report') }}
                        </a>
                        <a href="{{ route('owner.reports.inventory') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.reports.inventory') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Inventory') }}
                        </a>
                        <a href="{{ route('owner.reports.losses') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.reports.losses') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Losses') }}
                        </a>
                        <a href="{{ route('owner.reports.transfers') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.reports.transfers') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Transfers') }}
                        </a>
                        <a href="{{ route('warehouse.stock-returns') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('warehouse.stock-returns') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Stock Returns') }}
                        </a>
                        <a href="{{ route('owner.reports.custom.library') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.reports.custom.*') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Custom Reports') }}
                        </a>
                    </div>
                </div>

                <!-- Finance (Collapsible) -->
                <div>
                    <button @click="openFinance = !openFinance"
                            class="w-full flex items-center justify-between px-3 py-2 rounded-lg transition-all
                                   {{ request()->routeIs('owner.finance.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        <div class="flex items-center gap-3">
                            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span class="text-[14px] font-medium">{{ __('Finance') }}</span>
                        </div>
                        <svg class="w-4 h-4 transition-transform" :class="openFinance ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="openFinance" x-collapse class="ml-8 mt-1 space-y-1">
                        <a href="{{ route('owner.finance.daily') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.finance.daily') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Daily Close Report') }}
                        </a>
                        <a href="{{ route('owner.finance.overview') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.finance.overview') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Finance Overview') }}
                        </a>
                        <a href="{{ route('owner.finance.balances') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.finance.balances') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('MoMo & Bank Balances') }}
                        </a>
                        <a href="{{ route('owner.finance.income-statement') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.finance.income-statement') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Income Statement') }}
                        </a>
                        <a href="{{ route('owner.credit.writeoffs') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.credit.writeoffs') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Credit Write-offs') }}
                        </a>
                        <a href="{{ route('owner.credit.opening') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.credit.opening') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Old Credit') }}
                        </a>
                    </div>
                </div>

                <!-- Master Data (Collapsible) -->
                <div>
                    <button @click="openMasterData = !openMasterData"
                            class="w-full flex items-center justify-between px-3 py-2 rounded-lg transition-all
                                   {{ request()->routeIs('owner.categories.*') || request()->routeIs('owner.expense-categories.*') || request()->routeIs('owner.transporters.*') || request()->routeIs('owner.customers.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        <div class="flex items-center gap-3">
                            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                            </svg>
                            <span class="text-[14px] font-medium">{{ __('Master Data') }}</span>
                        </div>
                        <svg class="w-4 h-4 transition-transform" :class="openMasterData ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="openMasterData" x-collapse class="ml-8 mt-1 space-y-1">
                        <a href="{{ route('owner.categories.index') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.categories.*') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Product Categories') }}
                        </a>
                        <a href="{{ route('owner.expense-categories.index') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.expense-categories.*') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Expense Categories') }}
                        </a>
                        <a href="{{ route('owner.transporters.index') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.transporters.*') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Transporters') }}
                        </a>
                        <a href="{{ route('owner.customers.index') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.customers.*') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Customers') }}
                        </a>
                    </div>
                </div>

                <a href="{{ route('owner.users.index') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.users.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.users.*'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Users') }}</span>
                </a>

                <a href="{{ route('owner.activity-logs.index') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.activity-logs.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.activity-logs.*'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Activity Log') }}</span>
                </a>

                <a href="{{ route('owner.settings') }}" wire:navigate
                   class="flex items-center gap-2 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.settings') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.settings'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor"
                         viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Business Settings') }}</span>
                </a>

                <a href="{{ route('owner.system') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.system') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.system'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('System & Data') }}</span>
                </a>
            </div>

        @elseif(auth()->user()->isOwner())
            {{-- OWNER MENU — curated summary view. Products and All Boxes are
                 kept per explicit request (along with Users). Day-to-day
                 administration of Receive Stock, Locations, Master Data,
                 Activity Log, Business Settings, and System & Data lives
                 under the Admin role. Routes/permissions are unchanged — an
                 Owner who navigates to an admin URL directly still reaches
                 it; only the default nav surface is reduced. --}}
            <div>
                <div class="text-[13px] font-semibold text-[var(--text-dim)] uppercase tracking-wider mb-2 px-3">{{ __('Overview') }}</div>
                <div class="space-y-1">
                <a href="{{ route('owner.dashboard') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.dashboard') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.dashboard'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Dashboard') }}</span>
                </a>

                <a href="{{ route('owner.products.index') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.products.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.products.*'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Products') }}</span>
                </a>

                <a href="{{ route('owner.boxes.index') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.boxes.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.boxes.*'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('All Boxes') }}</span>
                </a>

                <a href="{{ route('owner.loose-boxes') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.loose-boxes') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.loose-boxes'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5a1.99 1.99 0 011.41.59l7 7a2 2 0 010 2.82l-5 5a2 2 0 01-2.82 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Loose Boxes') }}</span>
                </a>

                <a href="{{ route('owner.returned-items') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.returned-items') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.returned-items'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 15v-1a4 4 0 00-4-4H8m0 0l3 3m-3-3l3-3m9 14V5a2 2 0 00-2-2H6a2 2 0 00-2 2v16l4-2 4 2 4-2 4 2z"/>
                    </svg>
                    <span class="text-[14px] font-medium flex-1">{{ __('Returned Items') }}</span>
                    @if($this->returnedItemsCount > 0)
                        <span class="text-[11px] font-bold px-1.5 py-0.5 rounded-full bg-[var(--amber-dim)] text-[var(--amber)]">{{ $this->returnedItemsCount }}</span>
                    @endif
                </a>

                <!-- Reports (Collapsible) -->
                <div>
                    <button @click="openReports = !openReports"
                            class="w-full flex items-center justify-between px-3 py-2 rounded-lg transition-all
                                   {{ request()->routeIs('owner.reports.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        <div class="flex items-center gap-3">
                            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                            </svg>
                            <span class="text-[14px] font-medium">{{ __('Reports') }}</span>
                        </div>
                        <svg class="w-4 h-4 transition-transform" :class="openReports ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="openReports" x-collapse class="ml-8 mt-1 space-y-1">
                        <a href="{{ route('owner.reports.sales') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.reports.sales') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Sales') }}
                        </a>
                        <a href="{{ route('owner.reports.daily') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.reports.daily') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Daily Report') }}
                        </a>
                        <a href="{{ route('owner.reports.inventory') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.reports.inventory') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Inventory') }}
                        </a>
                        <a href="{{ route('owner.reports.losses') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.reports.losses') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Losses') }}
                        </a>
                        <a href="{{ route('owner.reports.transfers') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.reports.transfers') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Transfers') }}
                        </a>
                    </div>
                </div>

                <!-- Finance (Collapsible) -->
                <div>
                    <button @click="openFinance = !openFinance"
                            class="w-full flex items-center justify-between px-3 py-2 rounded-lg transition-all
                                   {{ request()->routeIs('owner.finance.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        <div class="flex items-center gap-3">
                            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span class="text-[14px] font-medium">{{ __('Finance') }}</span>
                        </div>
                        <svg class="w-4 h-4 transition-transform" :class="openFinance ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="openFinance" x-collapse class="ml-8 mt-1 space-y-1">
                        <a href="{{ route('owner.finance.daily') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.finance.daily') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Daily Close Report') }}
                        </a>
                        <a href="{{ route('owner.finance.overview') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.finance.overview') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Finance Overview') }}
                        </a>
                        <a href="{{ route('owner.finance.balances') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.finance.balances') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('MoMo & Bank Balances') }}
                        </a>
                        <a href="{{ route('owner.finance.income-statement') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.finance.income-statement') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Income Statement') }}
                        </a>
                        <a href="{{ route('owner.credit.writeoffs') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.credit.writeoffs') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Credit Write-offs') }}
                        </a>
                        <a href="{{ route('owner.credit.opening') }}" wire:navigate
                           class="block px-4 py-1.5 text-[13px] rounded-lg transition-colors
                                  {{ request()->routeIs('owner.credit.opening') ? 'bg-[var(--accent-dim)] text-[var(--accent)]' : 'text-[var(--text-dim)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                            {{ __('Old Credit') }}
                        </a>
                    </div>
                </div>

                <a href="{{ route('owner.users.index') }}" wire:navigate
                   class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                          {{ request()->routeIs('owner.users.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                    @if(request()->routeIs('owner.users.*'))
                        <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                    @endif
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                    <span class="text-[14px] font-medium">{{ __('Users') }}</span>
                </a>
                </div>
            </div>

        @elseif(auth()->user()->isWarehouseManager())
            {{-- WAREHOUSE MANAGER MENU --}}
            <!-- Overview Section -->
            <div>
                <div class="text-[13px] font-semibold text-[var(--text-dim)] uppercase tracking-wider mb-2 px-3">{{ __('Overview') }}</div>
                <div class="space-y-1">
                    <a href="{{ route('warehouse.dashboard') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('warehouse.dashboard') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('warehouse.dashboard'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Dashboard') }}</span>
                    </a>
                </div>
            </div>

            <!-- Inventory Section -->
            <div>
                <div class="text-[13px] font-semibold text-[var(--text-dim)] uppercase tracking-wider mb-2 px-3">{{ __('Inventory') }}</div>
                <div class="space-y-1">
                    <a href="{{ route('warehouse.inventory.boxes') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('warehouse.inventory.boxes') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('warehouse.inventory.boxes'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Boxes') }}</span>
                    </a>

                    <a href="{{ route('warehouse.inventory.stock-levels') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('warehouse.inventory.stock-levels') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('warehouse.inventory.stock-levels'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Stock Levels') }}</span>
                    </a>
                </div>
            </div>

            <!-- Operations Section -->
            <div>
                <div class="text-[13px] font-semibold text-[var(--text-dim)] uppercase tracking-wider mb-2 px-3">{{ __('Operations') }}</div>
                <div class="space-y-1">
                    <a href="{{ route('warehouse.transfers.index') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('warehouse.transfers.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('warehouse.transfers.*'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Transfers') }}</span>
                    </a>

                    <a href="{{ route('warehouse.stock-returns') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('warehouse.stock-returns') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('warehouse.stock-returns'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Returns from Shops') }}</span>
                    </a>

                    <a href="{{ route('warehouse.sales.fulfillment') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('warehouse.sales.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('warehouse.sales.*'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Fulfillment Queue') }}</span>
                    </a>

                    <a href="{{ route('warehouse.expense-requests.index') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('warehouse.expense-requests.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('warehouse.expense-requests.*'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Expense Requests') }}</span>
                    </a>
                </div>
            </div>

        @elseif(auth()->user()->isShopManager())
            {{-- SHOP MANAGER MENU --}}
            <!-- Overview Section -->
            <div>
                <div class="text-[13px] font-semibold text-[var(--text-dim)] uppercase tracking-wider mb-2 px-3">{{ __('Overview') }}</div>
                <div class="space-y-1">
                    <a href="{{ route('shop.dashboard') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.dashboard') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.dashboard'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Dashboard') }}</span>
                    </a>

                    <a href="{{ route('shop.pos') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.pos') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.pos'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Point of Sale') }}</span>
                    </a>

                    <a href="{{ route('shop.sales.index') }}" wire:navigate.reload
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.sales.index') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.sales.index'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Sales History') }}</span>
                    </a>

                </div>
            </div>

            <!-- Inventory Section -->
            <div>
                <div class="text-[13px] font-semibold text-[var(--text-dim)] uppercase tracking-wider mb-2 px-3">{{ __('Inventory') }}</div>
                <div class="space-y-1">
                    <a href="{{ route('shop.inventory.stock') }}" wire:navigate.reload
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.inventory.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.inventory.*'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Shop Stock') }}</span>
                    </a>

                    <a href="{{ route('shop.loose-boxes') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.loose-boxes') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.loose-boxes'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5a1.99 1.99 0 011.41.59l7 7a2 2 0 010 2.82l-5 5a2 2 0 01-2.82 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Loose Boxes') }}</span>
                    </a>

                    <a href="{{ route('shop.returned-items') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.returned-items') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.returned-items'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 15v-1a4 4 0 00-4-4H8m0 0l3 3m-3-3l3-3m9 14V5a2 2 0 00-2-2H6a2 2 0 00-2 2v16l4-2 4 2 4-2 4 2z"/>
                        </svg>
                        <span class="text-[14px] font-medium flex-1">{{ __('Returned Items') }}</span>
                        @if($this->returnedItemsCount > 0)
                            <span class="text-[11px] font-bold px-1.5 py-0.5 rounded-full bg-[var(--amber-dim)] text-[var(--amber)]">{{ $this->returnedItemsCount }}</span>
                        @endif
                    </a>

                    <a href="{{ route('shop.transfers.index') }}" wire:navigate.reload
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.transfers.index') && !request()->routeIs('shop.transfers.request') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.transfers.index') && !request()->routeIs('shop.transfers.request'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Transfers') }}</span>
                    </a>

                    <a href="{{ route('shop.transfers.request') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.transfers.request') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.transfers.request'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Request Transfer') }}</span>
                    </a>

                    <a href="{{ route('shop.transfers.returns') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.transfers.returns') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.transfers.returns'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Return to Warehouse') }}</span>
                    </a>
                </div>
            </div>

            <!-- Operations Section -->
            <div>
                <div class="text-[13px] font-semibold text-[var(--text-dim)] uppercase tracking-wider mb-2 px-3">{{ __('Operations') }}</div>
                <div class="space-y-1">
                    <a href="{{ route('shop.returns.index') }}" wire:navigate.reload
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.returns.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.returns.*'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Returns') }}</span>
                    </a>

                    <a href="{{ route('shop.damaged-goods.index') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.damaged-goods.*') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.damaged-goods.*'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Damaged Goods') }}</span>
                    </a>

                    <a href="{{ route('shop.credit-repayments') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.credit-repayments') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.credit-repayments'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 0h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Credit Repayments') }}</span>
                    </a>
                </div>
            </div>

            <!-- Cash & Day Close Section -->
            <div>
                <div class="text-[13px] font-semibold text-[var(--text-dim)] uppercase tracking-wider mb-2 px-3">{{ __('Cash & Daily Register') }}</div>
                <div class="space-y-1">
                    <a href="{{ route('shop.day-close.index') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.day-close.index') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.day-close.index'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Daily Register') }}</span>
                    </a>

                    <a href="{{ route('shop.day-close.close') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.day-close.close') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.day-close.close'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Close Register') }}</span>
                    </a>

                    <a href="{{ route('shop.reports.daily') }}" wire:navigate
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition-all relative
                              {{ request()->routeIs('shop.reports.daily') ? 'bg-[var(--accent-glow)] text-[var(--accent)]' : 'text-[var(--text-sub)] hover:bg-[var(--surface2)] hover:text-[var(--text)]' }}">
                        @if(request()->routeIs('shop.reports.daily'))
                            <div class="absolute left-0 top-0 bottom-0 w-0.5 bg-[var(--accent)] rounded-r"></div>
                        @endif
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V9m4 8V5m4 12v-6M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                        </svg>
                        <span class="text-[14px] font-medium">{{ __('Daily Report') }}</span>
                    </a>
                </div>
            </div>
        @endif
    </nav>

    <!-- User Info & Logout -->
    <div class="border-t border-r border-[var(--border)] p-4" style="border-color: var(--border); background: var(--surface);">
        <div class="flex items-center gap-3 mb-3">
            <div class="w-10 h-10 rounded-full flex items-center justify-center font-semibold text-white" style="background: linear-gradient(135deg, var(--accent), #6b8dff);">
                {{ strtoupper(substr(auth()->user()->name, 0, 2)) }}
            </div>
            <div class="flex-1 min-w-0">
                <div class="text-sm font-semibold truncate" style="color: var(--text);">
                    {{ auth()->user()->name }}
                </div>
                <div class="text-xs truncate" style="color: var(--text-sub);">
                    {{ auth()->user()->email }}
                </div>
            </div>
        </div>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            {{-- Quiet on purpose: signing out isn't the menu's main action (it's also in the user menu) --}}
            <button type="submit" class="sb-logout w-full flex items-center justify-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                </svg>
                {{ __('Logout') }}
            </button>
        </form>
    </div>
</div>
