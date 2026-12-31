<script lang="ts">
	import { listInvitations } from '#lib/api/invitations.js';
	import { listSessions } from '#lib/api/sessions.js';
	import { listUsers } from '#lib/api/users.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import { cn } from '#lib/utils.js';
	import InviteUserDialog from '#lib/components/users/invite-user-dialog.svelte';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import { Separator } from '#lib/components/ui/separator/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';
	import { HugeiconsIcon } from '@hugeicons/svelte';
	import { ArrowRight01Icon } from '@hugeicons/core-free-icons';

	let inviteOpen = $state(false);
	let sessionsCount = $state<number | null>(null);
	let sessionsLoading = $state(true);
	let usersCount = $state<number | null>(null);
	let usersLoading = $state(false);
	let pendingInvitationsCount = $state<number | null>(null);
	let pendingInvitationsLoading = $state(false);
	let invitationsReloadKey = $state(0);

	let lastInvitationsUserId: number | null = null;

	$effect(() => {
		const userId = auth.user?.id;
		if (!userId) {
			sessionsCount = null;
			sessionsLoading = false;
			return;
		}

		let cancelled = false;
		sessionsLoading = true;
		sessionsCount = null;

		listSessions()
			.then((items) => {
				if (!cancelled) {
					sessionsCount = items.length;
				}
			})
			.catch(() => {
				if (!cancelled) {
					sessionsCount = null;
				}
			})
			.finally(() => {
				if (!cancelled) {
					sessionsLoading = false;
				}
			});

		return () => {
			cancelled = true;
		};
	});

	$effect(() => {
		const userId = auth.user?.id;
		if (!userId || !auth.canManageUsers) {
			usersCount = null;
			usersLoading = false;
			return;
		}

		let cancelled = false;
		usersLoading = true;
		usersCount = null;

		listUsers({ per_page: 1 })
			.then((response) => {
				if (!cancelled) {
					usersCount = response.meta.total;
				}
			})
			.catch(() => {
				if (!cancelled) {
					usersCount = null;
				}
			})
			.finally(() => {
				if (!cancelled) {
					usersLoading = false;
				}
			});

		return () => {
			cancelled = true;
		};
	});

	$effect(() => {
		const userId = auth.user?.id;
		void invitationsReloadKey;
		if (!userId || !auth.canManageUsers) {
			lastInvitationsUserId = null;
			pendingInvitationsCount = null;
			pendingInvitationsLoading = false;
			return;
		}

		const isUserSwitch = lastInvitationsUserId !== userId;
		lastInvitationsUserId = userId;

		let cancelled = false;
		if (isUserSwitch) {
			pendingInvitationsLoading = true;
			pendingInvitationsCount = null;
		}

		listInvitations({ status: 'pending', page: 1 })
			.then((response) => {
				if (!cancelled) {
					pendingInvitationsCount = response.meta.total;
				}
			})
			.catch(() => {
				if (!cancelled && isUserSwitch) {
					pendingInvitationsCount = null;
				}
			})
			.finally(() => {
				if (!cancelled) {
					pendingInvitationsLoading = false;
				}
			});

		return () => {
			cancelled = true;
		};
	});

	function handleInvitationCreated() {
		if (pendingInvitationsCount !== null) {
			pendingInvitationsCount += 1;
		}
		invitationsReloadKey += 1;
	}
</script>

<svelte:head>
	<title>Home</title>
</svelte:head>

{#if auth.user}
	<div class="flex flex-col gap-8">
		<div class="flex flex-wrap items-center justify-between gap-4">
			<h1 class="text-2xl font-medium tracking-tight text-foreground">
				Welcome to Lemi, {auth.user.name}
			</h1>
			{#if auth.isAdmin}
				<Button type="button" onclick={() => (inviteOpen = true)}>Invite user</Button>
			{:else if auth.canManageUsers}
				<Button href="/users">Manage users</Button>
			{:else if !auth.user.two_factor_enabled}
				<Button href="/account?tab=two-factor">Enable two-factor</Button>
			{:else}
				<Button href="/account">Manage account</Button>
			{/if}
		</div>

		{#if !auth.user.two_factor_enabled && auth.canManageUsers}
			<Alert>
				<AlertDescription class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
					<span>Two-factor authentication is not enabled on your account.</span>
					<a href="/account?tab=two-factor" class="font-medium text-foreground">
						Enable two-factor
					</a>
				</AlertDescription>
			</Alert>
		{/if}

		<div class={cn('grid grid-cols-1 items-start gap-6', auth.canManageUsers && 'md:grid-cols-2')}>
			{#if auth.canManageUsers}
				<Card class="gap-2 pb-2">
					<CardHeader>
						<CardTitle>Workspace</CardTitle>
					</CardHeader>
					<CardContent class="px-0">
						<div class="flex flex-col">
							<div
								class="relative flex items-center justify-between gap-4 px-6 py-3 transition-colors duration-150 hover:bg-muted/50 has-[a:focus-visible]:bg-muted/50"
							>
								<a
									href="/users"
									class="text-sm font-medium text-foreground outline-none after:absolute after:inset-0 focus-visible:underline"
								>
									Users
								</a>
								<div class="flex shrink-0 items-center gap-2" aria-busy={usersLoading}>
									{#if usersLoading}
										<Skeleton class="h-4 w-8" />
									{:else}
										<span class="text-sm text-muted-foreground tabular-nums">
											{usersCount ?? '—'}
										</span>
									{/if}
									<HugeiconsIcon
										icon={ArrowRight01Icon}
										strokeWidth={2}
										class="size-4 shrink-0 text-muted-foreground"
										aria-hidden="true"
									/>
								</div>
							</div>
							<Separator />
							<div
								class="relative flex items-center justify-between gap-4 px-6 py-3 transition-colors duration-150 hover:bg-muted/50 has-[a:focus-visible]:bg-muted/50"
							>
								<a
									href="/users?tab=invitations&status=pending"
									class="text-sm font-medium text-foreground outline-none after:absolute after:inset-0 focus-visible:underline"
								>
									Pending invitations
								</a>
								<div class="flex shrink-0 items-center gap-2" aria-busy={pendingInvitationsLoading}>
									{#if pendingInvitationsLoading}
										<Skeleton class="h-4 w-8" />
									{:else}
										<span class="text-sm text-muted-foreground tabular-nums">
											{pendingInvitationsCount ?? '—'}
										</span>
									{/if}
									<HugeiconsIcon
										icon={ArrowRight01Icon}
										strokeWidth={2}
										class="size-4 shrink-0 text-muted-foreground"
										aria-hidden="true"
									/>
								</div>
							</div>
						</div>
					</CardContent>
				</Card>
			{/if}

			<Card class="gap-2 pb-2">
				<CardHeader>
					<CardTitle>Account</CardTitle>
				</CardHeader>
				<CardContent class="px-0">
					<div class="flex flex-col">
						<div
							class="relative flex items-center justify-between gap-4 px-6 py-3 transition-colors duration-150 hover:bg-muted/50 has-[a:focus-visible]:bg-muted/50"
						>
							<a
								href="/account?tab=sessions"
								class="text-sm font-medium text-foreground outline-none after:absolute after:inset-0 focus-visible:underline"
							>
								Active sessions
							</a>
							<div class="flex shrink-0 items-center gap-2" aria-busy={sessionsLoading}>
								{#if sessionsLoading}
									<Skeleton class="h-4 w-8" />
								{:else}
									<span class="text-sm text-muted-foreground tabular-nums">
										{sessionsCount ?? '—'}
									</span>
								{/if}
								<HugeiconsIcon
									icon={ArrowRight01Icon}
									strokeWidth={2}
									class="size-4 shrink-0 text-muted-foreground"
									aria-hidden="true"
								/>
							</div>
						</div>
						<Separator />
						<div
							class="relative flex items-center justify-between gap-4 px-6 py-3 transition-colors duration-150 hover:bg-muted/50 has-[a:focus-visible]:bg-muted/50"
						>
							<a
								href="/account?tab=two-factor"
								class="text-sm font-medium text-foreground outline-none after:absolute after:inset-0 focus-visible:underline"
							>
								Two-factor authentication
							</a>
							<div class="flex shrink-0 items-center gap-2">
								<span class="text-sm text-muted-foreground">
									{auth.user.two_factor_enabled ? 'Enabled' : 'Not enabled'}
								</span>
								<HugeiconsIcon
									icon={ArrowRight01Icon}
									strokeWidth={2}
									class="size-4 shrink-0 text-muted-foreground"
									aria-hidden="true"
								/>
							</div>
						</div>
						<Separator />
						<div
							class="relative flex items-center justify-between gap-4 px-6 py-3 transition-colors duration-150 hover:bg-muted/50 has-[a:focus-visible]:bg-muted/50"
						>
							<a
								href="/account?tab=password"
								class="text-sm font-medium text-foreground outline-none after:absolute after:inset-0 focus-visible:underline"
							>
								Password
							</a>
							<div class="flex shrink-0 items-center gap-2">
								<HugeiconsIcon
									icon={ArrowRight01Icon}
									strokeWidth={2}
									class="size-4 shrink-0 text-muted-foreground"
									aria-hidden="true"
								/>
							</div>
						</div>
					</div>
				</CardContent>
			</Card>
		</div>
	</div>

	{#if auth.isAdmin}
		<InviteUserDialog
			open={inviteOpen}
			onOpenChange={(open) => {
				inviteOpen = open;
			}}
			onCreated={handleInvitationCreated}
		/>
	{/if}
{/if}
