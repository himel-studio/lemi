<script lang="ts">
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { auth } from '#lib/stores/auth.svelte.js';
	import LemiLogo from '#lib/components/lemi-logo.svelte';
	import type { LayoutProps } from './$types';

	let { children }: LayoutProps = $props();
	const isLogin = $derived(page.url.pathname === '/login');

	$effect(() => {
		if (auth.initialized && auth.isAuthenticated) {
			const destination = auth.requiresTwoFactorSetup ? '/security/two-factor-setup' : '/';
			void goto(destination, { replace: true });
		}
	});
</script>

{#if !auth.isAuthenticated}
	<main class="flex min-h-screen items-center justify-center bg-background px-6 py-12">
		<div class="flex w-full max-w-sm flex-col gap-8">
			<div class="flex flex-col items-center gap-2.5 text-center">
				{#if isLogin}
					<LemiLogo class="size-8 text-foreground" />
					<h1 class="text-xl font-medium tracking-tight text-foreground">Lemi</h1>
				{:else}
					<a
						href="/login"
						class="inline-flex flex-col items-center gap-2.5 rounded-lg text-foreground outline-hidden focus-visible:ring-2 focus-visible:ring-ring"
					>
						<LemiLogo class="size-8" />
						<span class="text-base font-medium tracking-tight">Lemi</span>
					</a>
				{/if}
			</div>
			{@render children()}
		</div>
	</main>
{/if}
