<script lang="ts">
	import { confirmPassword } from '#lib/api/auth.js';
	import { getFieldError, isApiError } from '#lib/api/client.js';
	import type { ValidationErrors } from '#lib/types/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';

	interface Props {
		onConfirmed: () => void | Promise<void>;
		onCancel?: () => void;
		submitLabel?: string;
	}

	let { onConfirmed, onCancel, submitLabel = 'Confirm password' }: Props = $props();

	let password = $state('');
	let submitting = $state(false);
	let formError = $state<string | null>(null);
	let fieldErrors = $state<ValidationErrors>({});

	const passwordError = $derived(getFieldError(fieldErrors, 'password'));

	async function handleSubmit(event: SubmitEvent) {
		event.preventDefault();
		submitting = true;
		formError = null;
		fieldErrors = {};

		try {
			await confirmPassword({ password });
			password = '';
			await onConfirmed();
		} catch (error) {
			if (isApiError(error)) {
				fieldErrors = error.errors;
				const hasFieldErrors = Object.keys(error.errors).length > 0;
				if (!hasFieldErrors || error.status !== 422) {
					formError = error.message;
				}
			} else {
				formError = 'Unable to confirm password. Try again.';
			}
		} finally {
			submitting = false;
		}
	}
</script>

<div class="space-y-4 rounded-xl bg-muted/40 p-4">
	<p class="text-sm text-foreground">Confirm your password to continue.</p>

	{#if formError}
		<Alert variant="destructive">
			<AlertDescription>{formError}</AlertDescription>
		</Alert>
	{/if}

	<form class="space-y-4" onsubmit={handleSubmit} novalidate>
		<div class="space-y-2">
			<Label for="confirm-current-password">Current password</Label>
			<Input
				id="confirm-current-password"
				name="password"
				type="password"
				autocomplete="current-password"
				required
				aria-invalid={Boolean(passwordError)}
				aria-describedby={passwordError ? 'confirm-current-password-error' : undefined}
				bind:value={password}
			/>
			{#if passwordError}
				<p id="confirm-current-password-error" class="text-xs text-destructive">{passwordError}</p>
			{/if}
		</div>

		<div class="flex flex-wrap items-center gap-2">
			<Button type="submit" disabled={submitting}>
				{submitting ? 'Confirming...' : submitLabel}
			</Button>
			{#if onCancel}
				<Button type="button" variant="outline" disabled={submitting} onclick={onCancel}>
					Cancel
				</Button>
			{/if}
		</div>
	</form>
</div>
