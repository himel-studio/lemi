<script lang="ts">
	import { Card, CardContent, CardHeader } from '#lib/components/ui/card/index.js';
	import { Separator } from '#lib/components/ui/separator/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';
	import * as Table from '#lib/components/ui/table/index.js';

	interface Props {
		pathname: string;
		canManageUsers?: boolean | null;
	}

	let { pathname, canManageUsers = null }: Props = $props();

	const GUEST_PATHS = new Set([
		'/login',
		'/two-factor-challenge',
		'/forgot-password',
		'/reset-password',
		'/accept-invitation'
	]);

	const USER_SKELETON_ROWS = [
		{ name: 'w-28', email: 'w-44' },
		{ name: 'w-36', email: 'w-52' },
		{ name: 'w-32', email: 'w-40' },
		{ name: 'w-24', email: 'w-48' }
	];

	const isGuest = $derived(GUEST_PATHS.has(pathname));
	const showWorkspace = $derived(canManageUsers !== false);
	const isTwoFactorSetup = $derived(pathname === '/security/two-factor-setup');
	const isUsers = $derived(pathname === '/users' || pathname.startsWith('/users/'));
	const isAccount = $derived(pathname === '/account' || pathname.startsWith('/account/'));
</script>

{#if isGuest}
	<main
		class="flex min-h-screen items-center justify-center bg-background px-6 py-12"
		role="status"
		aria-busy="true"
	>
		<span class="sr-only">Loading</span>
		<div class="flex w-full max-w-sm flex-col gap-8">
			<div class="flex flex-col items-center gap-2.5">
				<Skeleton class="size-8 rounded-lg" />
				<Skeleton class={pathname === '/login' ? 'h-7 w-14' : 'h-6 w-12'} />
			</div>

			{#if pathname === '/login'}
				<div class="flex flex-col gap-4">
					<div class="flex flex-col gap-2">
						<Skeleton class="h-4 w-12" />
						<Skeleton class="h-9 w-full rounded-4xl" />
					</div>
					<div class="flex flex-col gap-2">
						<div class="flex items-center justify-between gap-2">
							<Skeleton class="h-4 w-20" />
							<Skeleton class="h-3.5 w-28" />
						</div>
						<Skeleton class="h-9 w-full rounded-4xl" />
					</div>
					<div class="flex items-center gap-2">
						<Skeleton class="h-5 w-9 rounded-full" />
						<Skeleton class="h-4 w-24" />
					</div>
					<Skeleton class="h-9 w-full rounded-4xl" />
				</div>
			{:else if pathname === '/accept-invitation'}
				<div class="flex flex-col gap-6">
					<Skeleton class="mx-auto h-7 w-36" />
					<div class="flex flex-col gap-4">
						<div class="flex flex-col gap-2 rounded-xl bg-muted/50 px-4 py-3">
							<div class="flex items-center justify-between gap-4">
								<Skeleton class="h-4 w-12" />
								<Skeleton class="h-4 w-44" />
							</div>
							<div class="flex items-center justify-between gap-4">
								<Skeleton class="h-4 w-10" />
								<Skeleton class="h-4 w-16" />
							</div>
						</div>
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-14" />
							<Skeleton class="h-9 w-full rounded-4xl" />
						</div>
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-20" />
							<Skeleton class="h-9 w-full rounded-4xl" />
							<Skeleton class="h-3.5 w-64 max-w-full" />
						</div>
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-32" />
							<Skeleton class="h-9 w-full rounded-4xl" />
						</div>
						<Skeleton class="h-9 w-full rounded-4xl" />
					</div>
				</div>
			{:else if pathname === '/reset-password'}
				<div class="flex flex-col gap-6">
					<Skeleton class="mx-auto h-7 w-36" />
					<div class="flex flex-col gap-4">
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-12" />
							<Skeleton class="h-9 w-full rounded-4xl" />
						</div>
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-24" />
							<Skeleton class="h-9 w-full rounded-4xl" />
							<Skeleton class="h-3.5 w-64 max-w-full" />
						</div>
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-32" />
							<Skeleton class="h-9 w-full rounded-4xl" />
						</div>
						<Skeleton class="h-9 w-full rounded-4xl" />
						<Skeleton class="mx-auto mt-2 h-4 w-24" />
					</div>
				</div>
			{:else if pathname === '/two-factor-challenge'}
				<div class="flex flex-col gap-6">
					<Skeleton class="mx-auto h-7 w-44" />
					<div class="flex flex-col gap-4">
						<div class="flex flex-col items-center gap-2">
							<Skeleton class="h-4 w-36" />
							<div class="flex items-center gap-2">
								<Skeleton class="h-9 w-28 rounded-4xl" />
								<Skeleton class="h-1 w-3 rounded-full" />
								<Skeleton class="h-9 w-28 rounded-4xl" />
							</div>
						</div>
						<Skeleton class="h-9 w-full rounded-4xl" />
						<div class="flex flex-col gap-2 pt-2">
							<Skeleton class="h-9 w-full rounded-4xl" />
							<Skeleton class="mx-auto h-4 w-24" />
						</div>
					</div>
				</div>
			{:else}
				<div class="flex flex-col gap-6">
					<Skeleton class="mx-auto h-7 w-40" />
					<div class="flex flex-col gap-4">
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-24" />
							<Skeleton class="h-9 w-full rounded-4xl" />
						</div>
						<Skeleton class="h-9 w-full rounded-4xl" />
						<Skeleton class="mx-auto mt-2 h-4 w-24" />
					</div>
				</div>
			{/if}
		</div>
	</main>
{:else}
	<div class="flex min-h-svh w-full bg-background" role="status" aria-busy="true">
		<span class="sr-only">Loading</span>
		<aside class="hidden w-12 shrink-0 flex-col border-r border-sidebar-border bg-sidebar md:flex">
			<div class="p-2">
				<Skeleton class="size-8 rounded-lg" />
			</div>
			<div class="mx-2 h-px bg-sidebar-border"></div>
			<div class="flex flex-1 flex-col gap-1 p-2">
				{#if !isTwoFactorSetup}
					<Skeleton class="size-8 rounded-lg" />
					{#if showWorkspace}
						<Skeleton class="size-8 rounded-lg" />
					{/if}
				{/if}
			</div>
			<div class="p-2">
				<Skeleton class="size-8 rounded-lg" />
			</div>
		</aside>

		<div class="flex min-w-0 flex-1 flex-col">
			<div class="flex h-12 items-center border-b border-border px-3 md:hidden">
				<Skeleton class="size-7 rounded-lg" />
			</div>

			<div class="mx-auto w-full max-w-5xl flex-1 px-4 py-8 sm:px-6">
				{#if pathname === '/'}
					<div class="flex flex-col gap-8">
						<div class="flex flex-wrap items-center justify-between gap-4">
							<Skeleton class="h-8 w-64 max-w-full" />
							<Skeleton class="h-9 w-28 rounded-4xl" />
						</div>

						<div class={showWorkspace ? 'grid grid-cols-1 items-start gap-6 md:grid-cols-2' : 'grid grid-cols-1 items-start gap-6'}>
							{#if showWorkspace}
								<Card class="gap-2 pb-2">
									<CardHeader>
										<Skeleton class="h-5 w-24" />
									</CardHeader>
									<CardContent class="px-0">
										<div class="flex flex-col">
											<div class="flex items-center justify-between gap-4 px-6 py-3">
												<Skeleton class="h-4 w-16" />
												<Skeleton class="h-4 w-10" />
											</div>
											<Separator />
											<div class="flex items-center justify-between gap-4 px-6 py-3">
												<Skeleton class="h-4 w-36" />
												<Skeleton class="h-4 w-10" />
											</div>
										</div>
									</CardContent>
								</Card>
							{/if}

							<Card class="gap-2 pb-2">
								<CardHeader>
									<Skeleton class="h-5 w-20" />
								</CardHeader>
								<CardContent class="px-0">
									<div class="flex flex-col">
										<div class="flex items-center justify-between gap-4 px-6 py-3">
											<Skeleton class="h-4 w-28" />
											<Skeleton class="h-4 w-10" />
										</div>
										<Separator />
										<div class="flex items-center justify-between gap-4 px-6 py-3">
											<Skeleton class="h-4 w-44" />
											<Skeleton class="h-4 w-20" />
										</div>
										<Separator />
										<div class="flex items-center justify-between gap-4 px-6 py-3">
											<Skeleton class="h-4 w-20" />
											<Skeleton class="h-4 w-4" />
										</div>
									</div>
								</CardContent>
							</Card>
						</div>
					</div>
				{:else if isUsers}
					<div class="flex flex-col gap-8">
						<Skeleton class="h-8 w-20" />
						<Skeleton class="h-9 w-44 rounded-4xl" />
						<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
							<div class="flex flex-col gap-2">
								<Skeleton class="h-4 w-14" />
								<Skeleton class="h-9 w-full rounded-4xl" />
							</div>
							<div class="flex flex-col gap-2">
								<Skeleton class="h-4 w-14" />
								<Skeleton class="h-9 w-full rounded-4xl" />
							</div>
							<div class="flex flex-col gap-2">
								<Skeleton class="h-4 w-14" />
								<Skeleton class="h-9 w-full rounded-4xl" />
							</div>
						</div>
						<div class="overflow-x-auto rounded-2xl border border-border">
							<Table.Root>
								<Table.Header>
									<Table.Row>
										<Table.Head><Skeleton class="h-4 w-12" /></Table.Head>
										<Table.Head><Skeleton class="h-4 w-12" /></Table.Head>
										<Table.Head><Skeleton class="h-4 w-10" /></Table.Head>
										<Table.Head><Skeleton class="h-4 w-12" /></Table.Head>
										<Table.Head class="text-right"><Skeleton class="ml-auto h-4 w-14" /></Table.Head>
									</Table.Row>
								</Table.Header>
								<Table.Body>
									{#each USER_SKELETON_ROWS as row, index (index)}
										<Table.Row>
											<Table.Cell><Skeleton class={`h-4 ${row.name}`} /></Table.Cell>
											<Table.Cell><Skeleton class={`h-4 ${row.email}`} /></Table.Cell>
											<Table.Cell><Skeleton class="h-8 w-28 rounded-4xl" /></Table.Cell>
											<Table.Cell><Skeleton class="h-4 w-14" /></Table.Cell>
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
					</div>
				{:else if isAccount}
					<div class="flex flex-col gap-8">
						<Skeleton class="h-8 w-28" />
						<Skeleton class="h-9 w-64 rounded-4xl" />
						<Card>
							<CardHeader>
								<Skeleton class="h-5 w-36" />
							</CardHeader>
							<CardContent class="flex max-w-md flex-col gap-4">
								<div class="flex flex-col gap-2">
									<Skeleton class="h-4 w-32" />
									<Skeleton class="h-9 w-full rounded-4xl" />
								</div>
								<div class="flex flex-col gap-2">
									<Skeleton class="h-4 w-28" />
									<Skeleton class="h-9 w-full rounded-4xl" />
								</div>
								<div class="flex flex-col gap-2">
									<Skeleton class="h-4 w-32" />
									<Skeleton class="h-9 w-full rounded-4xl" />
								</div>
								<Skeleton class="h-9 w-36 rounded-4xl" />
							</CardContent>
						</Card>
					</div>
				{:else if isTwoFactorSetup}
					<div class="mx-auto flex max-w-lg flex-col gap-6">
						<Skeleton class="h-8 w-72 max-w-full" />
						<Card>
							<CardHeader>
								<Skeleton class="h-5 w-36" />
							</CardHeader>
							<CardContent class="flex flex-col gap-4">
								<Skeleton class="h-4 w-full" />
								<Skeleton class="h-4 w-3/4" />
								<Skeleton class="h-9 w-28 rounded-4xl" />
							</CardContent>
						</Card>
					</div>
				{:else}
					<div class="flex flex-col gap-8">
						<Skeleton class="h-8 w-44" />
						<Card>
							<CardHeader>
								<Skeleton class="h-5 w-32" />
							</CardHeader>
							<CardContent class="flex flex-col gap-3">
								<Skeleton class="h-4 w-full" />
								<Skeleton class="h-4 w-5/6" />
								<Skeleton class="h-4 w-2/3" />
							</CardContent>
						</Card>
					</div>
				{/if}
			</div>
		</div>
	</div>
{/if}
