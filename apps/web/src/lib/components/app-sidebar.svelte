<script lang="ts">
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { auth } from '#lib/stores/auth.svelte.js';
	import type { User } from '#lib/types/auth.js';
	import LemiLogo from '#lib/components/lemi-logo.svelte';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import * as Sidebar from '#lib/components/ui/sidebar/index.js';
	import { useSidebar } from '#lib/components/ui/sidebar/index.js';
	import { HugeiconsIcon } from '@hugeicons/svelte';
	import {
		Home01Icon,
		Logout01Icon,
		UserAccountIcon,
		UserCircleIcon,
		UserGroupIcon
	} from '@hugeicons/core-free-icons';

	let {
		user,
		signingOut,
		onSignOut
	}: {
		user: User;
		signingOut: boolean;
		onSignOut: () => void | Promise<void>;
	} = $props();

	const sidebar = useSidebar();
	const pathname = $derived(page.url.pathname);

	function isNavActive(href: string): boolean {
		if (href === '/') {
			return pathname === '/';
		}
		return pathname === href || pathname.startsWith(`${href}/`);
	}
</script>

<Sidebar.Root collapsible="icon">
	<Sidebar.Header>
		<Sidebar.Menu>
			<Sidebar.MenuItem>
				{#if !auth.requiresTwoFactorSetup}
					<a
						href="/"
						aria-label="Lemi"
						onclick={() => sidebar.setOpenMobile(false)}
						class="ring-sidebar-ring flex h-9 w-full items-center gap-2 overflow-hidden rounded-lg px-3 py-2 text-left text-sm font-medium text-sidebar-foreground outline-hidden focus-visible:ring-2 group-data-[collapsible=icon]:size-8! group-data-[collapsible=icon]:p-2! [&_svg]:size-4 [&_svg]:shrink-0 [&>span:last-child]:truncate"
					>
						<LemiLogo />
						<span>Lemi</span>
					</a>
				{:else}
					<div
						class="flex h-9 w-full items-center gap-2 overflow-hidden rounded-lg px-3 py-2 text-left text-sm font-medium text-sidebar-foreground group-data-[collapsible=icon]:size-8! group-data-[collapsible=icon]:p-2! [&_svg]:size-4 [&_svg]:shrink-0 [&>span:last-child]:truncate"
					>
						<LemiLogo />
						<span>Lemi</span>
					</div>
				{/if}
			</Sidebar.MenuItem>
		</Sidebar.Menu>
	</Sidebar.Header>
	<Sidebar.Separator class="data-horizontal:w-auto" />
	<Sidebar.Content>
		{#if !auth.requiresTwoFactorSetup}
			<Sidebar.Group>
				<Sidebar.GroupContent>
					<Sidebar.Menu>
						<Sidebar.MenuItem>
							<Sidebar.MenuButton isActive={isNavActive('/')} tooltipContent="Home">
								{#snippet child({ props })}
									<a
										href="/"
										aria-label="Home"
										aria-current={isNavActive('/') ? 'page' : undefined}
										onclick={() => sidebar.setOpenMobile(false)}
										{...props}
									>
										<HugeiconsIcon icon={Home01Icon} strokeWidth={2} />
										<span>Home</span>
									</a>
								{/snippet}
							</Sidebar.MenuButton>
						</Sidebar.MenuItem>
						{#if auth.canManageUsers}
							<Sidebar.MenuItem>
								<Sidebar.MenuButton isActive={isNavActive('/users')} tooltipContent="Users">
									{#snippet child({ props })}
										<a
											href="/users"
											aria-label="Users"
											aria-current={isNavActive('/users') ? 'page' : undefined}
											onclick={() => sidebar.setOpenMobile(false)}
											{...props}
										>
											<HugeiconsIcon icon={UserGroupIcon} strokeWidth={2} />
											<span>Users</span>
										</a>
									{/snippet}
								</Sidebar.MenuButton>
							</Sidebar.MenuItem>
						{/if}
					</Sidebar.Menu>
				</Sidebar.GroupContent>
			</Sidebar.Group>
		{/if}
	</Sidebar.Content>

	<Sidebar.Footer>
		<Sidebar.Menu>
			<Sidebar.MenuItem>
				<DropdownMenu.Root>
					<DropdownMenu.Trigger>
						{#snippet child({ props })}
							<Sidebar.MenuButton
								isActive={isNavActive('/account')}
								tooltipContent={user.name}
								aria-label="User menu"
								{...props}
							>
								<HugeiconsIcon icon={UserCircleIcon} strokeWidth={2} />
								<span class="truncate">{user.name}</span>
							</Sidebar.MenuButton>
						{/snippet}
					</DropdownMenu.Trigger>
					<DropdownMenu.Content
						side={sidebar.isMobile ? 'top' : 'right'}
						align="end"
						sideOffset={8}
						class="min-w-56"
					>
						<DropdownMenu.Label class="font-normal">
							<div class="flex flex-col gap-0.5">
								<span class="truncate text-sm font-medium text-foreground">
									{user.name}
								</span>
								<span class="truncate text-xs text-muted-foreground">
									{user.email}
								</span>
							</div>
						</DropdownMenu.Label>
						<DropdownMenu.Separator />
						{#if !auth.requiresTwoFactorSetup}
							<DropdownMenu.Group>
								<DropdownMenu.Item
									onSelect={() => {
										sidebar.setOpenMobile(false);
										void goto('/account');
									}}
								>
									<HugeiconsIcon icon={UserAccountIcon} strokeWidth={2} />
									Account
								</DropdownMenu.Item>
							</DropdownMenu.Group>
							<DropdownMenu.Separator />
						{/if}
						<DropdownMenu.Group>
							<DropdownMenu.Item
								variant="destructive"
								disabled={signingOut}
								onSelect={() => {
									sidebar.setOpenMobile(false);
									void onSignOut();
								}}
							>
								<HugeiconsIcon icon={Logout01Icon} strokeWidth={2} />
								{signingOut ? 'Signing out...' : 'Sign out'}
							</DropdownMenu.Item>
						</DropdownMenu.Group>
					</DropdownMenu.Content>
				</DropdownMenu.Root>
			</Sidebar.MenuItem>
		</Sidebar.Menu>
	</Sidebar.Footer>
</Sidebar.Root>
