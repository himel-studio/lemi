<script lang="ts">
	import { goto } from '$app/navigation';
	import { auth } from '#lib/stores/auth.svelte.js';
	import LemiLogo from '#lib/components/LemiLogo.svelte';
	import type { LayoutProps } from './$types';

	let { children }: LayoutProps = $props();

	$effect(() => {
		if (auth.initialized && auth.isAuthenticated) {
			const destination = auth.requiresTwoFactorSetup ? '/security/two-factor-setup' : '/';
			void goto(destination, { replace: true });
		}
	});
</script>

{#if !auth.isAuthenticated}
	<div class="flex min-h-screen items-center justify-center bg-background px-4 py-12">
		<div class="flex w-full max-w-sm flex-col gap-6">
			<a
				href="/login"
				class="inline-flex self-start items-center gap-2 text-base font-medium tracking-tight text-foreground"
			>
				<LemiLogo />
				<span>Lemi</span>
			</a>
			{@render children()}
		</div>
	</div>
{/if}
