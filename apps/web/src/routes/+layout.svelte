<script lang="ts">
	import './layout.css';
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { setApiErrorHandler } from '#lib/api/client.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import PageShellSkeleton from '#lib/components/page-shell-skeleton.svelte';
	import type { LayoutProps } from './$types';

	const GUEST_PATHS = new Set([
		'/login',
		'/two-factor-challenge',
		'/forgot-password',
		'/reset-password',
		'/accept-invitation'
	]);

	let { children }: LayoutProps = $props();
	let revalidatingVisibility = $state(false);

	onMount(() => {
		const cleanupCrossTabSync = auth.initCrossTabSync();
		let visibilityCheckSeq = 0;

		const handleVisibilityChange = () => {
			if (document.visibilityState !== 'visible' || !auth.isAuthenticated) {
				return;
			}
			const seq = ++visibilityCheckSeq;
			revalidatingVisibility = true;
			void auth.refreshUser().finally(() => {
				if (seq === visibilityCheckSeq) {
					revalidatingVisibility = false;
				}
			});
		};

		document.addEventListener('visibilitychange', handleVisibilityChange);

		setApiErrorHandler((error) => {
			if (error.status === 401 || error.code === 'two_factor_verification_required') {
				auth.clear();
				if (!GUEST_PATHS.has(page.url.pathname)) {
					void goto('/login', { replace: true });
				}
				return;
			}

			if (error.status === 403 && error.code === 'account_deactivated') {
				auth.clear();
				auth.setLoginNotice('deactivated');
				void goto('/login', { replace: true });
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
				auth.setLoginNotice('deactivated');
				void goto('/login', { replace: true });
			}
		});

		return () => {
			document.removeEventListener('visibilitychange', handleVisibilityChange);
			cleanupCrossTabSync();
			setApiErrorHandler(null);
		};
	});
</script>

<svelte:head>
	<title>lemi</title>
</svelte:head>

{#if !auth.initialized || revalidatingVisibility}
	<PageShellSkeleton
		pathname={page.url.pathname}
		canManageUsers={auth.user ? auth.canManageUsers : null}
	/>
{:else}
	{@render children()}
{/if}
