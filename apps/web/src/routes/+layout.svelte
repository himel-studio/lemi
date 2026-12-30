<script lang="ts">
	import './layout.css';
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { setApiErrorHandler } from '#lib/api/client.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';
	import type { LayoutProps } from './$types';

	const GUEST_PATHS = new Set([
		'/login',
		'/two-factor-challenge',
		'/forgot-password',
		'/reset-password',
		'/accept-invitation'
	]);

	let { children }: LayoutProps = $props();

	onMount(() => {
		setApiErrorHandler((error) => {
			if (error.status === 401) {
				auth.clear();
				if (!GUEST_PATHS.has(page.url.pathname)) {
					void goto('/login', { replace: true });
				}
				return;
			}

			if (error.status === 403 && error.code === 'account_deactivated') {
				auth.clear();
				void goto('/login?reason=deactivated', { replace: true });
				return;
			}

			if (error.status === 403 && error.code === 'two_factor_required') {
				void auth.refreshUser().then(() => {
					if (page.url.pathname !== '/security/two-factor-setup') {
						void goto('/security/two-factor-setup', { replace: true });
					}
				});
			}
		});

		void auth.hydrate().then(() => {
			if (auth.consumeDeactivatedOnHydrate()) {
				void goto('/login?reason=deactivated', { replace: true });
			}
		});

		return () => {
			setApiErrorHandler(null);
		};
	});
</script>

<svelte:head>
	<title>lemi</title>
</svelte:head>

{#if !auth.initialized}
	<div class="min-h-screen bg-background">
		<div class="border-b border-border">
			<div class="mx-auto flex h-14 w-full max-w-5xl items-center justify-between px-4 sm:px-6">
				<Skeleton class="h-5 w-14" />
				<Skeleton class="h-8 w-24" />
			</div>
		</div>
		<div class="mx-auto w-full max-w-5xl space-y-6 px-4 py-8 sm:px-6">
			<Skeleton class="h-7 w-40" />
			<Skeleton class="h-44 w-full" />
		</div>
	</div>
{:else}
	{@render children()}
{/if}
