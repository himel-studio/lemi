<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { getFieldError, isApiError } from '#lib/api/client.js';
	import { acceptInvitation, previewInvitation } from '#lib/api/invitations.js';
	import { formatRole } from '#lib/format.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import type { InvitationPreview, ValidationErrors } from '#lib/types/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';

	let token = $state('');
	let paramsCaptured = $state(false);
	let loadingPreview = $state(true);
	let preview = $state<InvitationPreview | null>(null);
	let previewError = $state<string | null>(null);

	let name = $state('');
	let password = $state('');
	let passwordConfirmation = $state('');
	let submitting = $state(false);
	let formError = $state<string | null>(null);
	let fieldErrors = $state<ValidationErrors>({});

	const nameError = $derived(getFieldError(fieldErrors, 'name'));
	const passwordError = $derived(getFieldError(fieldErrors, 'password'));
	const confirmationError = $derived(getFieldError(fieldErrors, 'password_confirmation'));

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
				name = data.name ?? '';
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

	async function handleSubmit(event: SubmitEvent) {
		event.preventDefault();
		submitting = true;
		formError = null;
		fieldErrors = {};

		try {
			const user = await acceptInvitation(token, {
				name: name.trim(),
				password,
				password_confirmation: passwordConfirmation
			});
			auth.setUser(user);
		} catch (error) {
			if (isApiError(error)) {
				fieldErrors = error.errors;
				const visibleFieldError =
					getFieldError(error.errors, 'name') ||
					getFieldError(error.errors, 'password') ||
					getFieldError(error.errors, 'password_confirmation');
				const unmappedFieldError =
					getFieldError(error.errors, 'token') || getFieldError(error.errors, 'email');
				if (unmappedFieldError) {
					formError = unmappedFieldError;
				} else if (!visibleFieldError || error.status !== 422) {
					formError = error.message;
				}
			} else {
				formError = 'Unable to accept invitation. Try again.';
			}
		} finally {
			submitting = false;
		}
	}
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
	<CardContent class="space-y-4">
		{#if loadingPreview}
			<div class="space-y-4">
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
			<dl class="space-y-2 rounded-xl bg-muted/50 px-4 py-3 text-sm">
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

			<form class="space-y-4" onsubmit={handleSubmit} novalidate>
				<div class="space-y-2">
					<Label for="name">Name</Label>
					<Input
						id="name"
						name="name"
						type="text"
						autocomplete="name"
						required
						aria-invalid={Boolean(nameError)}
						aria-describedby={nameError ? 'invite-accept-name-error' : undefined}
						bind:value={name}
					/>
					{#if nameError}
						<p id="invite-accept-name-error" class="text-xs text-destructive">{nameError}</p>
					{/if}
				</div>

				<div class="space-y-2">
					<Label for="password">Password</Label>
					<Input
						id="password"
						name="password"
						type="password"
						autocomplete="new-password"
						required
						aria-invalid={Boolean(passwordError)}
						aria-describedby={passwordError ? 'invite-accept-password-hint invite-accept-password-error' : 'invite-accept-password-hint'}
						bind:value={password}
					/>
					<p id="invite-accept-password-hint" class="text-xs text-muted-foreground">
						At least 12 characters, with upper and lower case letters and a number.
					</p>
					{#if passwordError}
						<p id="invite-accept-password-error" class="text-xs text-destructive">{passwordError}</p>
					{/if}
				</div>

				<div class="space-y-2">
					<Label for="password_confirmation">Confirm password</Label>
					<Input
						id="password_confirmation"
						name="password_confirmation"
						type="password"
						autocomplete="new-password"
						required
						aria-invalid={Boolean(confirmationError)}
						aria-describedby={confirmationError ? 'invite-accept-confirmation-error' : undefined}
						bind:value={passwordConfirmation}
					/>
					{#if confirmationError}
						<p id="invite-accept-confirmation-error" class="text-xs text-destructive">{confirmationError}</p>
					{/if}
				</div>

				<Button type="submit" class="w-full" disabled={submitting}>
					{submitting ? 'Creating account...' : 'Create account'}
				</Button>
			</form>
		{/if}
	</CardContent>
</Card>
