<script lang="ts">
	import { goto } from '$app/navigation';
	import { isApiError } from '#lib/api/client.js';
	import {
		listUserSessions,
		revokeAllUserSessions,
		revokeUserSession
	} from '#lib/api/sessions.js';
	import { formatDateTime } from '#lib/format.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import type { SessionItem, User } from '#lib/types/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Badge } from '#lib/components/ui/badge/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import * as Dialog from '#lib/components/ui/dialog/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';

	interface Props {
		user: User | null;
		canRevoke: boolean;
		onClose: () => void;
	}

	let { user, canRevoke, onClose }: Props = $props();

	let sessions = $state<SessionItem[]>([]);
	let loading = $state(false);
	let loaded = $state(false);
	let errorMessage = $state<string | null>(null);
	let revokingId = $state<string | null>(null);
	let revokingAll = $state(false);
	let confirmingRevokeAll = $state(false);

	const open = $derived(user !== null);

	$effect(() => {
		const target = user;
		if (!target) {
			sessions = [];
			loaded = false;
			errorMessage = null;
			confirmingRevokeAll = false;
			return;
		}

		let cancelled = false;
		loading = true;
		loaded = false;
		errorMessage = null;
		confirmingRevokeAll = false;

		listUserSessions(target.id)
			.then((data) => {
				if (!cancelled) {
					sessions = data;
				}
			})
			.catch((error) => {
				if (!cancelled) {
					errorMessage = isApiError(error) ? error.message : 'Unable to load sessions.';
				}
			})
			.finally(() => {
				if (!cancelled) {
					loading = false;
					loaded = true;
				}
			});

		return () => {
			cancelled = true;
		};
	});

	async function handleRevokeOne(sessionId: string) {
		if (!user) {
			return;
		}
		revokingId = sessionId;
		errorMessage = null;
		try {
			await revokeUserSession(user.id, sessionId);
			sessions = sessions.filter((item) => item.id !== sessionId);
		} catch (error) {
			errorMessage = isApiError(error) ? error.message : 'Unable to revoke session.';
		} finally {
			revokingId = null;
		}
	}

	async function handleRevokeAll() {
		if (!user) {
			return;
		}
		const targetUserId = user.id;
		const isSelf = targetUserId === auth.user?.id;
		revokingAll = true;
		errorMessage = null;
		try {
			await revokeAllUserSessions(targetUserId);
			sessions = [];
			confirmingRevokeAll = false;
			if (isSelf) {
				auth.clear();
				onClose();
				await goto('/login', { replace: true });
			}
		} catch (error) {
			errorMessage = isApiError(error) ? error.message : 'Unable to revoke all sessions.';
		} finally {
			revokingAll = false;
		}
	}
</script>

<Dialog.Root
	{open}
	onOpenChange={(nextOpen) => {
		if (!nextOpen && !revokingAll) {
			onClose();
		}
	}}
>
	<Dialog.Content
		class="sm:max-w-xl"
		escapeKeydownBehavior={revokingAll ? 'ignore' : 'close'}
		interactOutsideBehavior={revokingAll ? 'ignore' : 'close'}
		showCloseButton={!revokingAll}
	>
		<Dialog.Header>
			<Dialog.Title>{user ? `${user.name} sessions` : 'Sessions'}</Dialog.Title>
			{#if user}
				<Dialog.Description>{user.email}</Dialog.Description>
			{/if}
		</Dialog.Header>

		<div class="space-y-4">
			{#if errorMessage}
				<Alert variant="destructive">
					<AlertDescription>{errorMessage}</AlertDescription>
				</Alert>
			{/if}

			{#if confirmingRevokeAll && canRevoke}
				<div class="space-y-3 rounded-xl bg-muted/40 p-4">
					<p class="text-sm text-foreground">
						Revoke every active session for {user?.name}? They will need to sign in again.
					</p>
					<div class="flex flex-wrap items-center gap-2">
						<Button
							type="button"
							variant="destructive"
							size="sm"
							disabled={revokingAll}
							onclick={handleRevokeAll}
						>
							{revokingAll ? 'Revoking...' : 'Revoke all sessions'}
						</Button>
						<Button
							type="button"
							variant="outline"
							size="sm"
							disabled={revokingAll}
							onclick={() => {
								confirmingRevokeAll = false;
							}}
						>
							Cancel
						</Button>
					</div>
				</div>
			{/if}

			{#if loading && !loaded}
				<div class="divide-y divide-border" role="status" aria-busy="true">
					<span class="sr-only">Loading sessions</span>
					<div class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-36" />
							<div class="flex items-center gap-3">
								<Skeleton class="h-3.5 w-24" />
								<Skeleton class="h-3.5 w-28" />
							</div>
						</div>
						{#if canRevoke}
							<Skeleton class="h-8 w-16 rounded-4xl" />
						{/if}
					</div>
					<div class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-44" />
							<div class="flex items-center gap-3">
								<Skeleton class="h-3.5 w-24" />
								<Skeleton class="h-3.5 w-28" />
							</div>
						</div>
						{#if canRevoke}
							<Skeleton class="h-8 w-16 rounded-4xl" />
						{/if}
					</div>
				</div>
			{:else if loaded && sessions.length === 0}
				<p class="text-sm text-muted-foreground">No active sessions.</p>
			{:else}
				<div class="max-h-80 divide-y divide-border overflow-y-auto">
					{#each sessions as session (session.id)}
						<div class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
							<div class="min-w-0 space-y-1">
								<div class="flex items-center gap-2">
									<span class="truncate text-sm font-medium text-foreground">
										{session.device || 'Unknown device'}
									</span>
									{#if session.is_current}
										<Badge variant="outline">Current</Badge>
									{/if}
								</div>
								<div class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
									<span class="font-mono">{session.ip_address || '—'}</span>
									<span class="tabular-nums">{formatDateTime(session.last_activity)}</span>
								</div>
							</div>

							{#if canRevoke && !session.is_current}
								<Button
									type="button"
									variant="outline"
									size="sm"
									disabled={revokingId === session.id || revokingAll}
									onclick={() => handleRevokeOne(session.id)}
								>
									{revokingId === session.id ? 'Revoking...' : 'Revoke'}
								</Button>
							{/if}
						</div>
					{/each}
				</div>
			{/if}
		</div>

		<Dialog.Footer class="flex-row flex-wrap items-center justify-between gap-2 sm:justify-between">
			<div>
				{#if canRevoke && sessions.length > 0 && !confirmingRevokeAll}
					<Button
						type="button"
						variant="destructive"
						size="sm"
						disabled={revokingAll}
						onclick={() => {
							confirmingRevokeAll = true;
						}}
					>
						Revoke all sessions
					</Button>
				{/if}
			</div>
			<Button type="button" variant="outline" disabled={revokingAll} onclick={onClose}>Close</Button>
		</Dialog.Footer>
	</Dialog.Content>
</Dialog.Root>
