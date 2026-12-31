<script lang="ts">
	import { createForm, Field, Form, reset } from '@formisch/svelte';
	import { confirmPassword } from '#lib/api/auth.js';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { confirmPasswordSchema, type ConfirmPasswordFormValues } from '#lib/schemas/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { PasswordInput } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';

	interface Props {
		onConfirmed: () => void | Promise<void>;
		onCancel?: () => void;
		submitLabel?: string;
	}

	let { onConfirmed, onCancel, submitLabel = 'Confirm password' }: Props = $props();

	const panelId = $props.id();
	const passwordInputId = `${panelId}-current-password`;
	const passwordErrorId = `${panelId}-current-password-error`;

	let formError = $state<string | null>(null);

	const form = createForm({
		schema: confirmPasswordSchema,
		initialInput: {
			password: ''
		}
	});

	async function handleSubmit(output: ConfirmPasswordFormValues) {
		formError = null;
		try {
			await confirmPassword({ password: output.password });
			reset(form);
			await onConfirmed();
		} catch (error) {
			formError = applyApiErrors(form, error, {
				fallbackMessage: 'Unable to confirm password. Try again.',
				fields: ['password']
			});
		}
	}
</script>

<div class="flex flex-col gap-4 rounded-xl bg-muted/40 p-4">
	<p class="text-sm text-foreground">Confirm your password to continue.</p>

	{#if formError}
		<Alert variant="destructive">
			<AlertDescription>{formError}</AlertDescription>
		</Alert>
	{/if}

	<Form of={form} onsubmit={handleSubmit} class="flex flex-col gap-4">
		<Field of={form} path={['password']}>
			{#snippet children(field)}
				<div class="flex flex-col gap-2">
					<Label for={passwordInputId}>Current password</Label>
					<PasswordInput
						{...field.props}
						id={passwordInputId}
						autocomplete="current-password"
						value={field.input ?? ''}
						aria-invalid={!!field.errors}
						aria-describedby={field.errors ? passwordErrorId : undefined}
					/>
					{#if field.errors}
						<p id={passwordErrorId} class="text-xs font-medium text-destructive">
							{field.errors[0]}
						</p>
					{/if}
				</div>
			{/snippet}
		</Field>

		<div class="flex flex-wrap items-center gap-2">
			<Button type="submit" disabled={form.isSubmitting}>
				{form.isSubmitting ? 'Confirming...' : submitLabel}
			</Button>
			{#if onCancel}
				<Button type="button" variant="outline" disabled={form.isSubmitting} onclick={onCancel}>
					Cancel
				</Button>
			{/if}
		</div>
	</Form>
</div>
