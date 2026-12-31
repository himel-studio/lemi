<script lang="ts">
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { auth } from '#lib/stores/auth.svelte.js';
	import AppSidebar from '#lib/components/app-sidebar.svelte';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import * as Sidebar from '#lib/components/ui/sidebar/index.js';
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
</script>

{#if canRenderContent && auth.user}
	<Sidebar.Provider bind:open={() => false, () => {}}>
		<AppSidebar user={auth.user} {signingOut} onSignOut={handleSignOut} />
		<Sidebar.Inset>
			<div class="flex h-12 items-center border-b border-border px-3 md:hidden">
				<Sidebar.Trigger aria-label="Open navigation" />
			</div>
			<div class="mx-auto w-full max-w-5xl flex-1 px-4 py-8 sm:px-6">
				{#if signOutUnconfirmed}
					<div class="mx-auto flex max-w-md flex-col gap-4">
						<Alert variant="destructive">
							<AlertDescription>
								{signOutError ?? 'Sign-out could not be confirmed. Your session may still be active.'}
							</AlertDescription>
						</Alert>
						<Button type="button" class="self-start" disabled={signingOut} onclick={handleSignOut}>
							{signingOut ? 'Signing out...' : 'Retry sign out'}
						</Button>
					</div>
				{:else}
					{@render children()}
				{/if}
			</div>
		</Sidebar.Inset>
	</Sidebar.Provider>
{/if}
