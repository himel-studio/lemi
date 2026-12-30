<script lang="ts">
	import { formatRole } from '#lib/format.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
</script>

<svelte:head>
	<title>Home</title>
</svelte:head>

{#if auth.user}
	<div class="space-y-8">
		<div class="flex flex-wrap items-center justify-between gap-4">
			<h1 class="text-2xl font-medium tracking-tight text-foreground">{auth.user.name}</h1>
			<div class="flex flex-wrap items-center gap-2">
				{#if auth.canManageUsers}
					<Button href="/users">Users</Button>
					<Button href="/account" variant="outline">Account</Button>
				{:else}
					<Button href="/account">Account</Button>
				{/if}
			</div>
		</div>

		<Card>
			<CardHeader>
				<CardTitle>Account details</CardTitle>
			</CardHeader>
			<CardContent>
				<dl class="divide-y divide-border text-sm">
					<div class="flex flex-col gap-1 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
						<dt class="text-muted-foreground">Email</dt>
						<dd class="font-medium text-foreground">{auth.user.email}</dd>
					</div>
					<div class="flex flex-col gap-1 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
						<dt class="text-muted-foreground">Role</dt>
						<dd class="font-medium text-foreground">{formatRole(auth.user.role)}</dd>
					</div>
					<div class="flex flex-col gap-1 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
						<dt class="text-muted-foreground">Two-factor authentication</dt>
						<dd class="font-medium text-foreground">
							{auth.user.two_factor_enabled ? 'Enabled' : 'Not enabled'}
						</dd>
					</div>
				</dl>
			</CardContent>
		</Card>
	</div>
{/if}
