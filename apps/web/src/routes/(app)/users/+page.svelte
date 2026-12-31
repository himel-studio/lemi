<script lang="ts">
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { isApiError } from '#lib/api/client.js';
	import {
		listInvitations,
		resendInvitation,
		revokeInvitation
	} from '#lib/api/invitations.js';
	import { listUsers, toggleUserStatus, updateUser } from '#lib/api/users.js';
	import { formatDate, formatInvitationStatus, formatRole } from '#lib/format.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import type {
		InvitationStatus,
		PaginationMeta,
		User,
		UserInvitation,
		UserRole
	} from '#lib/types/auth.js';
	import InviteUserDialog from '#lib/components/users/invite-user-dialog.svelte';
	import UserSessionsDialog from '#lib/components/users/user-sessions-dialog.svelte';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Badge } from '#lib/components/ui/badge/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import * as Dialog from '#lib/components/ui/dialog/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as Select from '#lib/components/ui/select/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';
	import * as Table from '#lib/components/ui/table/index.js';
	import * as Tabs from '#lib/components/ui/tabs/index.js';

	type UsersTab = 'users' | 'invitations';

	const VALID_TABS = new Set<UsersTab>(['users', 'invitations']);
	const VALID_ROLES = new Set<UserRole>(['user', 'staff', 'admin']);
	const VALID_USER_STATUSES = new Set(['active', 'inactive']);
	const VALID_INVITATION_STATUSES = new Set<InvitationStatus>([
		'pending',
		'accepted',
		'revoked',
		'expired'
	]);
	const USER_SKELETON_ROWS = [
		{ name: 'w-28', email: 'w-44' },
		{ name: 'w-36', email: 'w-52' },
		{ name: 'w-32', email: 'w-40' },
		{ name: 'w-24', email: 'w-48' }
	];
	const INVITATION_SKELETON_ROWS = [
		{ email: 'w-48', name: 'w-28' },
		{ email: 'w-40', name: 'w-32' },
		{ email: 'w-52', name: 'w-24' }
	];

	$effect(() => {
		if (auth.initialized && auth.isAuthenticated && !auth.canManageUsers) {
			void goto('/', { replace: true });
		}
	});

	const activeTab = $derived.by<UsersTab>(() => {
		const param = page.url.searchParams.get('tab');
		return param && VALID_TABS.has(param as UsersTab) ? (param as UsersTab) : 'users';
	});

	let searchQuery = $state('');
	const roleFilter = $derived.by(() => {
		const param = page.url.searchParams.get('role');
		return param && VALID_ROLES.has(param as UserRole) ? param : 'all';
	});
	const userStatusFilter = $derived.by(() => {
		const param = page.url.searchParams.get('status');
		return param && VALID_USER_STATUSES.has(param) ? param : 'all';
	});
	const invitationStatusFilter = $derived.by(() => {
		const param = page.url.searchParams.get('status');
		return param && VALID_INVITATION_STATUSES.has(param as InvitationStatus) ? param : 'all';
	});
	const currentPage = $derived.by(() => {
		const raw = Number(page.url.searchParams.get('page') ?? '1');
		return Number.isInteger(raw) && raw > 0 ? raw : 1;
	});

	function updateQuery(updates: Record<string, string | number | null>) {
		const url = new URL(page.url.href);
		for (const [key, value] of Object.entries(updates)) {
			if (value === null || value === '' || value === 'all' || (key === 'page' && value === 1)) {
				url.searchParams.delete(key);
			} else {
				url.searchParams.set(key, String(value));
			}
		}
		void goto(`${url.pathname}${url.search}`, {
			replace: true,
			reset: false
		});
	}

	function setTab(nextTab: string) {
		if (!VALID_TABS.has(nextTab as UsersTab) || nextTab === activeTab) {
			return;
		}
		if (searchDebounceTimer) {
			clearTimeout(searchDebounceTimer);
			searchDebounceTimer = null;
		}
		searchQuery = '';
		searchDraft = '';
		updateQuery({
			tab: nextTab,
			role: null,
			status: null,
			page: null
		});
	}

	let searchDraft = $state('');
	let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

	$effect(() => {
		return () => {
			if (searchDebounceTimer) {
				clearTimeout(searchDebounceTimer);
				searchDebounceTimer = null;
			}
		};
	});

	function handleSearchInput(event: Event) {
		const value = (event.currentTarget as HTMLInputElement).value;
		searchDraft = value;
		if (searchDebounceTimer) {
			clearTimeout(searchDebounceTimer);
		}
		searchDebounceTimer = setTimeout(() => {
			searchDebounceTimer = null;
			const nextSearch = value.trim();
			if (nextSearch !== searchQuery) {
				searchQuery = nextSearch;
				if (currentPage !== 1) {
					updateQuery({ page: null });
				}
			}
		}, 300);
	}

	function handleSearchSubmit(event: SubmitEvent) {
		event.preventDefault();
		if (searchDebounceTimer) {
			clearTimeout(searchDebounceTimer);
			searchDebounceTimer = null;
		}
		const nextSearch = searchDraft.trim();
		if (nextSearch !== searchQuery) {
			searchQuery = nextSearch;
			if (currentPage !== 1) {
				updateQuery({ page: null });
			}
		}
	}

	let users = $state<User[]>([]);
	let usersMeta = $state<PaginationMeta | null>(null);
	let usersLoading = $state(false);
	let usersLoaded = $state(false);
	let usersError = $state<string | null>(null);
	let updatingRoleId = $state<number | null>(null);
	let roleResetKey = $state(0);
	let togglingStatusId = $state<number | null>(null);
	let deactivateTarget = $state<User | null>(null);
	let deactivateError = $state<string | null>(null);
	let sessionsTarget = $state<User | null>(null);

	let invitations = $state<UserInvitation[]>([]);
	let invitationsMeta = $state<PaginationMeta | null>(null);
	let invitationsLoading = $state(false);
	let invitationsLoaded = $state(false);
	let invitationsError = $state<string | null>(null);
	let invitationsNotice = $state<string | null>(null);
	let inviteDialogOpen = $state(false);
	let resendingId = $state<number | null>(null);
	let revokingInvitationId = $state<number | null>(null);
	let revokeInvitationTarget = $state<UserInvitation | null>(null);
	let revokeInvitationError = $state<string | null>(null);
	let invitationsReloadKey = $state(0);

	$effect(() => {
		if (!auth.canManageUsers || activeTab !== 'users') {
			return;
		}
		const params = {
			search: searchQuery || undefined,
			role: roleFilter !== 'all' ? roleFilter : undefined,
			status: userStatusFilter !== 'all' ? userStatusFilter : undefined,
			page: currentPage
		};

		let cancelled = false;
		usersLoading = true;
		usersError = null;

		listUsers(params)
			.then((response) => {
				if (cancelled) {
					return;
				}
				if (
					response.data.length === 0 &&
					response.meta.current_page > response.meta.last_page &&
					response.meta.last_page >= 1
				) {
					updateQuery({ page: response.meta.last_page });
					return;
				}
				users = response.data;
				usersMeta = response.meta;
			})
			.catch((error) => {
				if (cancelled) {
					return;
				}
				usersError = isApiError(error) ? error.message : 'Unable to load users.';
			})
			.finally(() => {
				if (!cancelled) {
					usersLoading = false;
					usersLoaded = true;
				}
			});

		return () => {
			cancelled = true;
		};
	});

	$effect(() => {
		const _reload = invitationsReloadKey;
		if (!auth.canManageUsers || activeTab !== 'invitations') {
			return;
		}
		const params = {
			status: invitationStatusFilter !== 'all' ? invitationStatusFilter : undefined,
			page: currentPage
		};

		let cancelled = false;
		invitationsLoading = true;
		invitationsError = null;

		listInvitations(params)
			.then((response) => {
				if (cancelled) {
					return;
				}
				if (
					response.data.length === 0 &&
					response.meta.current_page > response.meta.last_page &&
					response.meta.last_page >= 1
				) {
					updateQuery({ page: response.meta.last_page });
					return;
				}
				invitations = response.data;
				invitationsMeta = response.meta;
			})
			.catch((error) => {
				if (cancelled) {
					return;
				}
				invitationsError = isApiError(error) ? error.message : 'Unable to load invitations.';
			})
			.finally(() => {
				if (!cancelled) {
					invitationsLoading = false;
					invitationsLoaded = true;
				}
			});

		return () => {
			cancelled = true;
		};
	});

	function canToggleStatus(target: User): boolean {
		if (!auth.user || target.id === auth.user.id) {
			return false;
		}
		if (auth.isAdmin) {
			return true;
		}
		return auth.isStaff && target.role === 'user';
	}

	function canViewSessions(target: User): boolean {
		if (auth.isAdmin) {
			return true;
		}
		return auth.isStaff && target.role === 'user';
	}

	function openDeactivateDialog(target: User) {
		deactivateError = null;
		deactivateTarget = target;
	}

	function closeDeactivateDialog() {
		if (togglingStatusId !== null) {
			return;
		}
		deactivateError = null;
		deactivateTarget = null;
	}

	function openRevokeInvitationDialog(invitation: UserInvitation) {
		revokeInvitationError = null;
		revokeInvitationTarget = invitation;
	}

	function closeRevokeInvitationDialog() {
		if (revokingInvitationId !== null) {
			return;
		}
		revokeInvitationError = null;
		revokeInvitationTarget = null;
	}

	async function handleRoleChange(target: User, nextRole: string) {
		if (!VALID_ROLES.has(nextRole as UserRole) || nextRole === target.role) {
			return;
		}
		updatingRoleId = target.id;
		usersError = null;
		try {
			const updated = await updateUser(target.id, { role: nextRole as UserRole });
			users = users.map((item) => (item.id === updated.id ? updated : item));
		} catch (error) {
			usersError = isApiError(error) ? error.message : 'Unable to update role.';
			roleResetKey += 1;
		} finally {
			updatingRoleId = null;
		}
	}

	async function handleSetUserActive(target: User, nextActive: boolean) {
		togglingStatusId = target.id;
		if (nextActive) {
			usersError = null;
		} else {
			deactivateError = null;
		}
		try {
			const updated = await toggleUserStatus(target.id, nextActive);
			users = users.map((item) => (item.id === updated.id ? updated : item));
			deactivateError = null;
			deactivateTarget = null;
		} catch (error) {
			const message = isApiError(error) ? error.message : 'Unable to update account status.';
			if (nextActive) {
				usersError = message;
			} else {
				deactivateError = message;
			}
		} finally {
			togglingStatusId = null;
		}
	}

	async function handleResendInvitation(invitation: UserInvitation) {
		resendingId = invitation.id;
		invitationsError = null;
		invitationsNotice = null;
		try {
			const updated = await resendInvitation(invitation.id);
			invitations = invitations.map((item) => (item.id === updated.id ? updated : item));
			invitationsNotice = `Invitation resent to ${updated.email}.`;
		} catch (error) {
			invitationsError = isApiError(error) ? error.message : 'Unable to resend invitation.';
		} finally {
			resendingId = null;
		}
	}

	async function handleConfirmRevokeInvitation() {
		const target = revokeInvitationTarget;
		if (!target) {
			return;
		}
		revokingInvitationId = target.id;
		revokeInvitationError = null;
		invitationsNotice = null;
		try {
			await revokeInvitation(target.id);
			revokeInvitationError = null;
			revokeInvitationTarget = null;
			invitationsNotice = `Invitation for ${target.email} has been revoked.`;
			invitationsReloadKey += 1;
		} catch (error) {
			revokeInvitationError = isApiError(error)
				? error.message
				: 'Unable to revoke invitation.';
		} finally {
			revokingInvitationId = null;
		}
	}

	function roleFilterLabel(value: string): string {
		if (value === 'admin' || value === 'staff' || value === 'user') {
			return formatRole(value);
		}
		return 'All roles';
	}

	function userStatusLabel(value: string): string {
		if (value === 'active') {
			return 'Active';
		}
		if (value === 'inactive') {
			return 'Inactive';
		}
		return 'All statuses';
	}

	function invitationStatusFilterLabel(value: string): string {
		if (VALID_INVITATION_STATUSES.has(value as InvitationStatus)) {
			return formatInvitationStatus(value as InvitationStatus);
		}
		return 'All statuses';
	}

	function invitationBadgeVariant(
		status: InvitationStatus
	): 'outline' | 'secondary' | 'destructive' {
		if (status === 'pending') {
			return 'outline';
		}
		if (status === 'revoked') {
			return 'destructive';
		}
		return 'secondary';
	}
</script>

<svelte:head>
	<title>Users</title>
</svelte:head>

{#if auth.canManageUsers}
	<div class="space-y-8">
		<div class="flex flex-wrap items-center justify-between gap-4">
			<h1 class="text-2xl font-medium tracking-tight text-foreground">Users</h1>
			{#if auth.isAdmin && activeTab === 'invitations'}
				<Button type="button" onclick={() => (inviteDialogOpen = true)}>Invite user</Button>
			{/if}
		</div>

		<Tabs.Root value={activeTab} onValueChange={setTab} class="space-y-6">
			<Tabs.List>
				<Tabs.Trigger value="users">Users</Tabs.Trigger>
				<Tabs.Trigger value="invitations">Invitations</Tabs.Trigger>
			</Tabs.List>

			<Tabs.Content value="users" class="space-y-6">
				<form
					class="grid grid-cols-1 gap-4 sm:grid-cols-3"
					onsubmit={handleSearchSubmit}
				>
					<div class="space-y-2">
						<Label for="users-search">Search</Label>
						<Input
							id="users-search"
							type="search"
							placeholder="Name or email"
							value={searchDraft}
							oninput={handleSearchInput}
						/>
					</div>

					<div class="space-y-2">
						<Label for="users-role-filter">Role</Label>
						<Select.Root
							type="single"
							value={roleFilter}
							onValueChange={(value) => {
								updateQuery({ role: value, page: null });
							}}
						>
							<Select.Trigger id="users-role-filter" class="w-full">
								<span>{roleFilterLabel(roleFilter)}</span>
							</Select.Trigger>
							<Select.Content>
								<Select.Item value="all" label="All roles" />
								<Select.Item value="admin" label="Admin" />
								<Select.Item value="staff" label="Staff" />
								<Select.Item value="user" label="User" />
							</Select.Content>
						</Select.Root>
					</div>

					<div class="space-y-2">
						<Label for="users-status-filter">Status</Label>
						<Select.Root
							type="single"
							value={userStatusFilter}
							onValueChange={(value) => {
								updateQuery({ status: value, page: null });
							}}
						>
							<Select.Trigger id="users-status-filter" class="w-full">
								<span>{userStatusLabel(userStatusFilter)}</span>
							</Select.Trigger>
							<Select.Content>
								<Select.Item value="all" label="All statuses" />
								<Select.Item value="active" label="Active" />
								<Select.Item value="inactive" label="Inactive" />
							</Select.Content>
						</Select.Root>
					</div>
				</form>

				{#if usersError}
					<Alert variant="destructive">
						<AlertDescription>{usersError}</AlertDescription>
					</Alert>
				{/if}

				{#if usersLoading && !usersLoaded}
					<div
						class="overflow-x-auto rounded-2xl border border-border"
						role="status"
						aria-busy="true"
					>
						<span class="sr-only">Loading users</span>
						<Table.Root>
							<Table.Header>
								<Table.Row>
									<Table.Head>Name</Table.Head>
									<Table.Head>Email</Table.Head>
									<Table.Head>Role</Table.Head>
									<Table.Head>Status</Table.Head>
									<Table.Head class="text-right">Actions</Table.Head>
								</Table.Row>
							</Table.Header>
							<Table.Body>
								{#each USER_SKELETON_ROWS as row, index (index)}
									<Table.Row>
										<Table.Cell>
											<Skeleton class={`h-4 ${row.name}`} />
										</Table.Cell>
										<Table.Cell>
											<Skeleton class={`h-4 ${row.email}`} />
										</Table.Cell>
										<Table.Cell>
											{#if auth.isAdmin}
												<Skeleton class="h-8 w-28 rounded-4xl" />
											{:else}
												<Skeleton class="h-4 w-14" />
											{/if}
										</Table.Cell>
										<Table.Cell>
											<Skeleton class="h-4 w-14" />
										</Table.Cell>
										<Table.Cell class="text-right">
											<div class="inline-flex items-center justify-end gap-2">
												<Skeleton class="h-8 w-20 rounded-4xl" />
												<Skeleton class="h-8 w-24 rounded-4xl" />
											</div>
										</Table.Cell>
									</Table.Row>
								{/each}
							</Table.Body>
						</Table.Root>
					</div>
				{:else if usersLoaded && users.length === 0}
					<p class="py-8 text-sm text-muted-foreground">No users match the current filters.</p>
				{:else}
					<div class="overflow-x-auto rounded-2xl border border-border">
						<Table.Root>
							<Table.Header>
								<Table.Row>
									<Table.Head>Name</Table.Head>
									<Table.Head>Email</Table.Head>
									<Table.Head>Role</Table.Head>
									<Table.Head>Status</Table.Head>
									<Table.Head class="text-right">Actions</Table.Head>
								</Table.Row>
							</Table.Header>
							<Table.Body>
								{#each users as item (item.id)}
									<Table.Row>
										<Table.Cell class="font-medium whitespace-nowrap">
											{item.name}
										</Table.Cell>
										<Table.Cell class="text-muted-foreground whitespace-nowrap">
											{item.email}
										</Table.Cell>
										<Table.Cell class="whitespace-nowrap">
											{#if auth.isAdmin}
												{#key `${item.role}-${roleResetKey}`}
													<Select.Root
														type="single"
														value={item.role}
														disabled={item.id === auth.user?.id || updatingRoleId === item.id}
														onValueChange={(value) => handleRoleChange(item, value)}
													>
														<Select.Trigger
															size="sm"
															class="w-28"
															aria-label={`Role for ${item.name}`}
														>
															<span>{formatRole(item.role)}</span>
														</Select.Trigger>
														<Select.Content>
															<Select.Item value="user" label="User" />
															<Select.Item value="staff" label="Staff" />
															<Select.Item value="admin" label="Admin" />
														</Select.Content>
													</Select.Root>
												{/key}
											{:else}
												{formatRole(item.role)}
											{/if}
										</Table.Cell>
										<Table.Cell class="whitespace-nowrap">
											{#if !item.is_active}
												<Badge variant="secondary">Inactive</Badge>
											{/if}
										</Table.Cell>
										<Table.Cell class="text-right whitespace-nowrap">
											<div class="inline-flex items-center justify-end gap-2">
												{#if canViewSessions(item)}
													<Button
														type="button"
														variant="outline"
														size="sm"
														onclick={() => {
															sessionsTarget = item;
														}}
													>
														Sessions
													</Button>
												{/if}

												{#if canToggleStatus(item)}
													{#if item.is_active}
														<Button
															type="button"
															variant="outline"
															size="sm"
															disabled={togglingStatusId === item.id}
															onclick={() => openDeactivateDialog(item)}
														>
															Deactivate
														</Button>
													{:else}
														<Button
															type="button"
															variant="outline"
															size="sm"
															disabled={togglingStatusId === item.id}
															onclick={() => handleSetUserActive(item, true)}
														>
															{togglingStatusId === item.id ? 'Activating...' : 'Activate'}
														</Button>
													{/if}
												{/if}
											</div>
										</Table.Cell>
									</Table.Row>
								{/each}
							</Table.Body>
						</Table.Root>
					</div>

					{#if usersMeta && usersMeta.last_page > 1}
						<div class="flex flex-wrap items-center justify-between gap-4">
							<p class="text-sm text-muted-foreground tabular-nums">
								Page {usersMeta.current_page} of {usersMeta.last_page}
							</p>
							<div class="flex items-center gap-2">
								<Button
									type="button"
									variant="outline"
									size="sm"
									disabled={usersMeta.current_page <= 1}
									onclick={() => updateQuery({ page: usersMeta!.current_page - 1 })}
								>
									Previous
								</Button>
								<Button
									type="button"
									variant="outline"
									size="sm"
									disabled={usersMeta.current_page >= usersMeta.last_page}
									onclick={() => updateQuery({ page: usersMeta!.current_page + 1 })}
								>
									Next
								</Button>
							</div>
						</div>
					{/if}
				{/if}
			</Tabs.Content>

			<Tabs.Content value="invitations" class="space-y-6">
				<div class="max-w-xs space-y-2">
					<Label for="invitations-status-filter">Status</Label>
					<Select.Root
						type="single"
						value={invitationStatusFilter}
						onValueChange={(value) => {
							updateQuery({ status: value, page: null });
						}}
					>
						<Select.Trigger id="invitations-status-filter" class="w-full">
							<span>{invitationStatusFilterLabel(invitationStatusFilter)}</span>
						</Select.Trigger>
						<Select.Content>
							<Select.Item value="all" label="All statuses" />
							<Select.Item value="pending" label="Pending" />
							<Select.Item value="accepted" label="Accepted" />
							<Select.Item value="revoked" label="Revoked" />
							<Select.Item value="expired" label="Expired" />
						</Select.Content>
					</Select.Root>
				</div>

				{#if invitationsNotice}
					<Alert>
						<AlertDescription>{invitationsNotice}</AlertDescription>
					</Alert>
				{/if}

				{#if invitationsError}
					<Alert variant="destructive">
						<AlertDescription>{invitationsError}</AlertDescription>
					</Alert>
				{/if}

				{#if invitationsLoading && !invitationsLoaded}
					<div
						class="overflow-x-auto rounded-2xl border border-border"
						role="status"
						aria-busy="true"
					>
						<span class="sr-only">Loading invitations</span>
						<Table.Root>
							<Table.Header>
								<Table.Row>
									<Table.Head>Email</Table.Head>
									<Table.Head>Name</Table.Head>
									<Table.Head>Role</Table.Head>
									<Table.Head>Status</Table.Head>
									<Table.Head>Expires</Table.Head>
									{#if auth.isAdmin}
										<Table.Head class="text-right">Actions</Table.Head>
									{/if}
								</Table.Row>
							</Table.Header>
							<Table.Body>
								{#each INVITATION_SKELETON_ROWS as row, index (index)}
									<Table.Row>
										<Table.Cell>
											<Skeleton class={`h-4 ${row.email}`} />
										</Table.Cell>
										<Table.Cell>
											<Skeleton class={`h-4 ${row.name}`} />
										</Table.Cell>
										<Table.Cell>
											<Skeleton class="h-4 w-14" />
										</Table.Cell>
										<Table.Cell>
											<Skeleton class="h-5 w-16 rounded-full" />
										</Table.Cell>
										<Table.Cell>
											<Skeleton class="h-4 w-24" />
										</Table.Cell>
										{#if auth.isAdmin}
											<Table.Cell class="text-right">
												<div class="inline-flex items-center justify-end gap-2">
													<Skeleton class="h-8 w-16 rounded-4xl" />
													<Skeleton class="h-8 w-16 rounded-4xl" />
												</div>
											</Table.Cell>
										{/if}
									</Table.Row>
								{/each}
							</Table.Body>
						</Table.Root>
					</div>
				{:else if invitationsLoaded && invitations.length === 0}
					<p class="py-8 text-sm text-muted-foreground">
						{invitationStatusFilter !== 'all'
							? 'No invitations match the selected status.'
							: auth.isAdmin
								? 'No invitations yet. Invite a user to send one.'
								: 'No invitations yet.'}
					</p>
				{:else}
					<div class="overflow-x-auto rounded-2xl border border-border">
						<Table.Root>
							<Table.Header>
								<Table.Row>
									<Table.Head>Email</Table.Head>
									<Table.Head>Name</Table.Head>
									<Table.Head>Role</Table.Head>
									<Table.Head>Status</Table.Head>
									<Table.Head>Expires</Table.Head>
									{#if auth.isAdmin}
										<Table.Head class="text-right">Actions</Table.Head>
									{/if}
								</Table.Row>
							</Table.Header>
							<Table.Body>
								{#each invitations as invitation (invitation.id)}
									<Table.Row>
										<Table.Cell class="font-medium whitespace-nowrap">
											{invitation.email}
										</Table.Cell>
										<Table.Cell class="text-muted-foreground whitespace-nowrap">
											{invitation.name || '—'}
										</Table.Cell>
										<Table.Cell class="whitespace-nowrap">
											{formatRole(invitation.role)}
										</Table.Cell>
										<Table.Cell class="whitespace-nowrap">
											{#if invitation.status === 'accepted'}
												<span class="text-sm text-muted-foreground">Accepted</span>
											{:else}
												<Badge variant={invitationBadgeVariant(invitation.status)}>
													{formatInvitationStatus(invitation.status)}
												</Badge>
											{/if}
										</Table.Cell>
										<Table.Cell class="text-muted-foreground whitespace-nowrap tabular-nums">
											{formatDate(invitation.expires_at)}
										</Table.Cell>
										{#if auth.isAdmin}
											<Table.Cell class="text-right whitespace-nowrap">
												{#if invitation.status === 'pending' || invitation.status === 'expired'}
													<div class="inline-flex items-center justify-end gap-2">
														<Button
															type="button"
															variant="outline"
															size="sm"
															disabled={resendingId === invitation.id}
															onclick={() => handleResendInvitation(invitation)}
														>
															{resendingId === invitation.id ? 'Resending...' : 'Resend'}
														</Button>
														<Button
															type="button"
															variant="outline"
															size="sm"
															disabled={revokingInvitationId === invitation.id}
															onclick={() => openRevokeInvitationDialog(invitation)}
														>
															Revoke
														</Button>
													</div>
												{/if}
											</Table.Cell>
										{/if}
									</Table.Row>
								{/each}
							</Table.Body>
						</Table.Root>
					</div>

					{#if invitationsMeta && invitationsMeta.last_page > 1}
						<div class="flex flex-wrap items-center justify-between gap-4">
							<p class="text-sm text-muted-foreground tabular-nums">
								Page {invitationsMeta.current_page} of {invitationsMeta.last_page}
							</p>
							<div class="flex items-center gap-2">
								<Button
									type="button"
									variant="outline"
									size="sm"
									disabled={invitationsMeta.current_page <= 1}
									onclick={() => updateQuery({ page: invitationsMeta!.current_page - 1 })}
								>
									Previous
								</Button>
								<Button
									type="button"
									variant="outline"
									size="sm"
									disabled={invitationsMeta.current_page >= invitationsMeta.last_page}
									onclick={() => updateQuery({ page: invitationsMeta!.current_page + 1 })}
								>
									Next
								</Button>
							</div>
						</div>
					{/if}
				{/if}
			</Tabs.Content>
		</Tabs.Root>
	</div>

	<UserSessionsDialog
		user={sessionsTarget}
		canRevoke={auth.isAdmin}
		onClose={() => {
			sessionsTarget = null;
		}}
	/>

	{#if auth.isAdmin}
		<InviteUserDialog
			open={inviteDialogOpen}
			onOpenChange={(nextOpen) => {
				inviteDialogOpen = nextOpen;
			}}
			onCreated={(created) => {
				invitationsNotice = `Invitation sent to ${created.email}.`;
				invitationsReloadKey += 1;
			}}
		/>
	{/if}

	<Dialog.Root
		open={deactivateTarget !== null}
		onOpenChange={(nextOpen) => {
			if (!nextOpen) {
				closeDeactivateDialog();
			}
		}}
	>
		<Dialog.Content
			escapeKeydownBehavior={togglingStatusId !== null ? 'ignore' : 'close'}
			interactOutsideBehavior={togglingStatusId !== null ? 'ignore' : 'close'}
			showCloseButton={togglingStatusId === null}
		>
			<Dialog.Header>
				<Dialog.Title>Deactivate account</Dialog.Title>
				<Dialog.Description>
					Deactivating {deactivateTarget?.name} signs them out and blocks access until reactivated.
				</Dialog.Description>
			</Dialog.Header>
			{#if deactivateError}
				<Alert variant="destructive">
					<AlertDescription>{deactivateError}</AlertDescription>
				</Alert>
			{/if}
			<Dialog.Footer>
				<Button
					type="button"
					variant="outline"
					disabled={togglingStatusId !== null}
					onclick={closeDeactivateDialog}
				>
					Cancel
				</Button>
				<Button
					type="button"
					variant="destructive"
					disabled={togglingStatusId !== null}
					onclick={() => {
						if (deactivateTarget) {
							void handleSetUserActive(deactivateTarget, false);
						}
					}}
				>
					{togglingStatusId !== null ? 'Deactivating...' : 'Deactivate'}
				</Button>
			</Dialog.Footer>
		</Dialog.Content>
	</Dialog.Root>

	<Dialog.Root
		open={revokeInvitationTarget !== null}
		onOpenChange={(nextOpen) => {
			if (!nextOpen) {
				closeRevokeInvitationDialog();
			}
		}}
	>
		<Dialog.Content
			escapeKeydownBehavior={revokingInvitationId !== null ? 'ignore' : 'close'}
			interactOutsideBehavior={revokingInvitationId !== null ? 'ignore' : 'close'}
			showCloseButton={revokingInvitationId === null}
		>
			<Dialog.Header>
				<Dialog.Title>Revoke invitation</Dialog.Title>
				<Dialog.Description>
					Revoking this invitation invalidates the link sent to {revokeInvitationTarget?.email}.
				</Dialog.Description>
			</Dialog.Header>
			{#if revokeInvitationError}
				<Alert variant="destructive">
					<AlertDescription>{revokeInvitationError}</AlertDescription>
				</Alert>
			{/if}
			<Dialog.Footer>
				<Button
					type="button"
					variant="outline"
					disabled={revokingInvitationId !== null}
					onclick={closeRevokeInvitationDialog}
				>
					Cancel
				</Button>
				<Button
					type="button"
					variant="destructive"
					disabled={revokingInvitationId !== null}
					onclick={handleConfirmRevokeInvitation}
				>
					{revokingInvitationId !== null ? 'Revoking...' : 'Revoke invitation'}
				</Button>
			</Dialog.Footer>
		</Dialog.Content>
	</Dialog.Root>
{/if}
