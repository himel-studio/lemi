<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { createForm, Field, Form, reset } from '@formisch/svelte';
	import { isApiError } from '#lib/api/client.js';
	import { acceptInvitation, previewInvitation } from '#lib/api/invitations.js';
	import { formatRole } from '#lib/format.js';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { acceptInvitationSchema, type AcceptInvitationFormValues } from '#lib/schemas/auth.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import type { InvitationPreview } from '#lib/types/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Input, PasswordInput } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';

	let token = $state('');
	let paramsCaptured = $state(false);
	let loadingPreview = $state(true);
	let preview = $state<InvitationPreview | null>(null);
	let previewError = $state<string | null>(null);
	let formError = $state<string | null>(null);

	const form = createForm({
		schema: acceptInvitationSchema,
		initialInput: {
			name: '',
			password: '',
			password_confirmation: ''
		}
	});

	async function handleSubmit(output: AcceptInvitationFormValues) {
		formError = null;
		try {
			const user = await acceptInvitation(token, {
				name: output.name,
				password: output.password,
				password_confirmation: output.password_confirmation
			});
			auth.setUser(user);
		} catch (error) {
			formError = applyApiErrors(form, error, {
				fallbackMessage: 'Unable to accept invitation. Try again.',
				fields: ['name', 'password', 'password_confirmation']
			});
		}
	}

	onMount(() => {
		let cancelled = false;

		if (!paramsCaptured) {
			token = page.url.searchParams.get('token') ?? '';
			paramsCaptured = true;
			void goto(page.url.pathname, { state: {}, shallow: true, replace: true });
		}

		const currentToken = token;
		if (!currentToken) {
			loadingPreview = false;
			preview = null;
			previewError = 'This invitation link is invalid or incomplete.';
			return;
		}

		loadingPreview = true;
		preview = null;
		previewError = null;

		previewInvitation(currentToken)
			.then((data) => {
				if (cancelled) {
					return;
				}
				preview = data;
				reset(form, {
					initialInput: {
						name: data.name ?? '',
						password: '',
						password_confirmation: ''
					}
				});
			})
			.catch((error) => {
				if (cancelled) {
					return;
				}
				previewError = isApiError(error)
					? error.message
					: 'This invitation link is invalid or has expired.';
			})
			.finally(() => {
				if (!cancelled) {
					loadingPreview = false;
				}
			});

		return () => {
			cancelled = true;
		};
	});
</script>

<svelte:head>
	<title>Accept invitation</title>
</svelte:head>

<div class="flex flex-col gap-6">
	<h1 class="text-center text-lg font-medium tracking-tight text-foreground">Accept invitation</h1>

	<div class="flex flex-col gap-4">
		{#if loadingPreview}
			<div class="flex flex-col gap-4" role="status" aria-busy="true">
				<span class="sr-only">Loading invitation</span>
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
		{:else if previewError || !preview}
			<Alert variant="destructive">
				<AlertDescription>
					{previewError || 'This invitation link is invalid or has expired.'}
				</AlertDescription>
			</Alert>
			<div class="pt-2 text-center">
				<a
					href="/login"
					class="text-sm text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
				>
					Back to sign in
				</a>
			</div>
		{:else}
			<dl class="flex flex-col gap-2 rounded-xl bg-muted/50 px-4 py-3 text-sm">
				<div class="flex items-center justify-between gap-4">
					<dt class="text-muted-foreground">Email</dt>
					<dd class="truncate font-medium text-foreground">{preview.email}</dd>
				</div>
				<div class="flex items-center justify-between gap-4">
					<dt class="text-muted-foreground">Role</dt>
					<dd class="font-medium text-foreground">{formatRole(preview.role)}</dd>
				</div>
			</dl>

			{#if formError}
				<Alert variant="destructive">
					<AlertDescription>{formError}</AlertDescription>
				</Alert>
			{/if}

			<Form of={form} onsubmit={handleSubmit} class="flex flex-col gap-4">
				<Field of={form} path={['name']}>
					{#snippet children(field)}
						<div class="flex flex-col gap-2">
							<Label for="accept-invite-name">Name</Label>
							<Input
								{...field.props}
								id="accept-invite-name"
								type="text"
								autocomplete="name"
								value={field.input ?? ''}
								aria-invalid={!!field.errors}
								aria-describedby={field.errors ? 'accept-invite-name-error' : undefined}
							/>
							{#if field.errors}
								<p id="accept-invite-name-error" class="text-xs font-medium text-destructive">
									{field.errors[0]}
								</p>
							{/if}
						</div>
					{/snippet}
				</Field>

				<Field of={form} path={['password']}>
					{#snippet children(field)}
						<div class="flex flex-col gap-2">
							<Label for="accept-invite-password">Password</Label>
							<PasswordInput
								{...field.props}
								id="accept-invite-password"
								autocomplete="new-password"
								value={field.input ?? ''}
								aria-invalid={!!field.errors}
								aria-describedby={field.errors
									? 'accept-invite-password-description accept-invite-password-error'
									: 'accept-invite-password-description'}
							/>
							<p id="accept-invite-password-description" class="text-xs text-muted-foreground">
								At least 12 characters, with upper and lower case letters and a number.
							</p>
							{#if field.errors}
								<p
									id="accept-invite-password-error"
									class="text-xs font-medium text-destructive"
								>
									{field.errors[0]}
								</p>
							{/if}
						</div>
					{/snippet}
				</Field>

				<Field of={form} path={['password_confirmation']}>
					{#snippet children(field)}
						<div class="flex flex-col gap-2">
							<Label for="accept-invite-password-confirmation">Confirm password</Label>
							<PasswordInput
								{...field.props}
								id="accept-invite-password-confirmation"
								autocomplete="new-password"
								value={field.input ?? ''}
								aria-invalid={!!field.errors}
								aria-describedby={field.errors
									? 'accept-invite-password-confirmation-error'
									: undefined}
							/>
							{#if field.errors}
								<p
									id="accept-invite-password-confirmation-error"
									class="text-xs font-medium text-destructive"
								>
									{field.errors[0]}
								</p>
							{/if}
						</div>
					{/snippet}
				</Field>

				<Button type="submit" class="w-full" disabled={form.isSubmitting}>
					{form.isSubmitting ? 'Creating account...' : 'Create account'}
				</Button>
			</Form>
		{/if}
	</div>
</div>
