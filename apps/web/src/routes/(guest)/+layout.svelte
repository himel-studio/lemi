<script lang="ts">
	import { goto } from '$app/navigation';
	import { auth } from '#lib/stores/auth.svelte.js';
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
		<div class="w-full max-w-sm space-y-6">
			<a href="/login" class="inline-block text-base font-medium tracking-tight text-foreground">
				lemi
			</a>
			{@render children()}
		</div>
	</div>
{/if}
