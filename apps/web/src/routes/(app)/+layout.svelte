<script lang="ts">
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { auth } from '#lib/stores/auth.svelte.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import { HugeiconsIcon } from '@hugeicons/svelte';
	import { ArrowDown01Icon } from '@hugeicons/core-free-icons';
	import type { LayoutProps } from './$types';

	let { children }: LayoutProps = $props();
	let signingOut = $state(false);
	let signOutUnconfirmed = $state(false);
	let signOutError = $state<string | null>(null);

	const pathname = $derived(page.url.pathname);
	const canRenderContent = $derived(
		auth.isAuthenticated &&
			(!auth.requiresTwoFactorSetup || pathname === '/security/two-factor-setup')
	);

	$effect(() => {
		if (!auth.initialized) {
			return;
		}
		if (!auth.isAuthenticated) {
			void goto('/login', { replace: true });
			return;
		}
		if (auth.requiresTwoFactorSetup && pathname !== '/security/two-factor-setup') {
			void goto('/security/two-factor-setup', { replace: true });
		}
	});

	async function handleSignOut() {
		signingOut = true;
		try {
			await auth.logout();
			signOutUnconfirmed = false;
			signOutError = null;
			await goto('/login', { replace: true });
		} catch {
			signOutUnconfirmed = true;
			signOutError = 'Sign-out could not be confirmed. Your session may still be active.';
		} finally {
			signingOut = false;
		}
	}

	function isNavActive(href: string): boolean {
		if (href === '/') {
			return pathname === '/';
		}
		return pathname === href || pathname.startsWith(`${href}/`);
	}
</script>

{#if canRenderContent && auth.user}
	<div class="min-h-screen bg-background">
		<header class="border-b border-border bg-background">
			<div class="mx-auto flex h-14 w-full max-w-5xl items-center justify-between gap-2 px-4 sm:gap-4 sm:px-6">
				<div class="flex min-w-0 items-center gap-2 sm:gap-6">
					{#if auth.requiresTwoFactorSetup}
						<span class="text-base font-medium tracking-tight text-foreground">lemi</span>
					{:else}
						<a href="/" class="shrink-0 text-base font-medium tracking-tight text-foreground">lemi</a>
						<nav aria-label="Primary" class="flex min-w-0 items-center gap-1">
							<a
								href="/"
								aria-current={isNavActive('/') ? 'page' : undefined}
								class="rounded-full px-2 py-1.5 text-sm font-medium transition-colors duration-150 sm:px-3 {isNavActive('/')
									? 'bg-muted text-foreground'
									: 'text-muted-foreground hover:text-foreground'}"
							>
								Home
							</a>
							{#if auth.canManageUsers}
								<a
									href="/users"
									aria-current={isNavActive('/users') ? 'page' : undefined}
									class="rounded-full px-2 py-1.5 text-sm font-medium transition-colors duration-150 sm:px-3 {isNavActive('/users')
										? 'bg-muted text-foreground'
										: 'text-muted-foreground hover:text-foreground'}"
								>
									Users
								</a>
							{/if}
							<a
								href="/account"
								aria-current={isNavActive('/account') ? 'page' : undefined}
								class="rounded-full px-2 py-1.5 text-sm font-medium transition-colors duration-150 sm:px-3 {isNavActive('/account')
									? 'bg-muted text-foreground'
									: 'text-muted-foreground hover:text-foreground'}"
							>
								Account
							</a>
						</nav>
					{/if}
				</div>

				<div class="flex shrink-0 items-center gap-2">
					{#if auth.requiresTwoFactorSetup}
						<Button variant="outline" size="sm" disabled={signingOut} onclick={handleSignOut}>
							{signingOut ? 'Signing out...' : 'Sign out'}
						</Button>
					{:else}
						<DropdownMenu.Root>
							<DropdownMenu.Trigger>
								{#snippet child({ props })}
									<Button
										variant="outline"
										size="sm"
										class="max-w-24 sm:max-w-48"
										{...props}
									>
										<span class="truncate">{auth.user?.name}</span>
										<HugeiconsIcon icon={ArrowDown01Icon} strokeWidth={2} class="size-3.5 text-muted-foreground" />
									</Button>
								{/snippet}
							</DropdownMenu.Trigger>
							<DropdownMenu.Content align="end">
								<DropdownMenu.Label class="font-normal">
									<div class="flex flex-col gap-0.5">
										<span class="truncate text-sm font-medium text-foreground">
											{auth.user.name}
										</span>
										<span class="truncate text-xs text-muted-foreground">
											{auth.user.email}
										</span>
									</div>
								</DropdownMenu.Label>
								<DropdownMenu.Separator />
								<DropdownMenu.Item onSelect={() => void goto('/account')}>
									Account
								</DropdownMenu.Item>
								<DropdownMenu.Item
									variant="destructive"
									disabled={signingOut}
									onSelect={handleSignOut}
								>
									{signingOut ? 'Signing out...' : 'Sign out'}
								</DropdownMenu.Item>
							</DropdownMenu.Content>
						</DropdownMenu.Root>
					{/if}
				</div>
			</div>
		</header>

		<main class="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6">
			{#if signOutUnconfirmed}
				<div class="mx-auto max-w-md space-y-4">
					<Alert variant="destructive">
						<AlertDescription>
							{signOutError ?? 'Sign-out could not be confirmed. Your session may still be active.'}
						</AlertDescription>
					</Alert>
					<Button type="button" disabled={signingOut} onclick={handleSignOut}>
						{signingOut ? 'Signing out...' : 'Retry sign out'}
					</Button>
				</div>
			{:else}
				{@render children()}
			{/if}
		</main>
	</div>
{/if}
