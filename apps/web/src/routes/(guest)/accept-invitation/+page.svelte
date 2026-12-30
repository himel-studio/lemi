<script lang="ts">
	import { onMount } from 'svelte';
	import { fromAction } from 'svelte/attachments';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { defaults, superForm } from 'sveltekit-superforms';
	import { zod4Client } from 'sveltekit-superforms/adapters';
	import { isApiError } from '#lib/api/client.js';
	import { acceptInvitation, previewInvitation } from '#lib/api/invitations.js';
	import { formatRole } from '#lib/format.js';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { acceptInvitationSchema } from '#lib/schemas/auth.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import type { InvitationPreview } from '#lib/types/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import * as Form from '#lib/components/ui/form/index.js';
	import { Input, PasswordInput } from '#lib/components/ui/input/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';

	let token = $state('');
	let paramsCaptured = $state(false);
	let loadingPreview = $state(true);
	let preview = $state<InvitationPreview | null>(null);
	let previewError = $state<string | null>(null);
	let formError = $state<string | null>(null);

	const form = superForm(
		defaults(
			{
				name: '',
				password: '',
				password_confirmation: ''
			},
			zod4Client(acceptInvitationSchema)
		),
		{
			id: 'accept-invitation-form',
			SPA: true,
			validators: zod4Client(acceptInvitationSchema),
			resetForm: false,
			onUpdate: async ({ form: updatedForm }) => {
				formError = null;
				if (!updatedForm.valid) {
					return;
				}

				try {
					const user = await acceptInvitation(token, {
						name: updatedForm.data.name.trim(),
						password: updatedForm.data.password,
						password_confirmation: updatedForm.data.password_confirmation
					});
					auth.setUser(user);
				} catch (error) {
					formError = applyApiErrors(updatedForm, error, {
						fallbackMessage: 'Unable to accept invitation. Try again.'
					});
				}
			}
		}
	);

	const { form: formData, enhance, submitting } = form;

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
				form.form.update(
					(current) => ({
						...current,
						name: data.name ?? ''
					}),
					{ taint: false }
				);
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

<Card>
	<CardHeader>
		<CardTitle>
			<h1 class="text-lg font-medium">Accept invitation</h1>
		</CardTitle>
	</CardHeader>
	<CardContent class="flex flex-col gap-4">
		{#if loadingPreview}
			<div class="flex flex-col gap-4">
				<Skeleton class="h-14 w-full" />
				<Skeleton class="h-9 w-full" />
				<Skeleton class="h-9 w-full" />
				<Skeleton class="h-9 w-full" />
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

			<form method="POST" class="flex flex-col gap-4" {@attach fromAction(enhance)} novalidate>
				<Form.Field {form} name="name">
					<Form.Control>
						{#snippet children({ props })}
							<Form.Label>Name</Form.Label>
							<Input
								{...props}
								type="text"
								autocomplete="name"
								bind:value={$formData.name}
							/>
						{/snippet}
					</Form.Control>
					<Form.FieldErrors />
				</Form.Field>

				<Form.Field {form} name="password">
					<Form.Control>
						{#snippet children({ props })}
							<Form.Label>Password</Form.Label>
							<PasswordInput
								{...props}
								autocomplete="new-password"
								bind:value={$formData.password}
							/>
						{/snippet}
					</Form.Control>
					<Form.Description>
						At least 12 characters, with upper and lower case letters and a number.
					</Form.Description>
					<Form.FieldErrors />
				</Form.Field>

				<Form.Field {form} name="password_confirmation">
					<Form.Control>
						{#snippet children({ props })}
							<Form.Label>Confirm password</Form.Label>
							<PasswordInput
								{...props}
								autocomplete="new-password"
								bind:value={$formData.password_confirmation}
							/>
						{/snippet}
					</Form.Control>
					<Form.FieldErrors />
				</Form.Field>

				<Form.Button class="w-full" disabled={$submitting}>
					{$submitting ? 'Creating account...' : 'Create account'}
				</Form.Button>
			</form>
		{/if}
	</CardContent>
</Card>
