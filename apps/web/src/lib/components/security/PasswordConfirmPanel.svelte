<script lang="ts">
	import { fromAction } from 'svelte/attachments';
	import { defaults, superForm } from 'sveltekit-superforms';
	import { zod4Client } from 'sveltekit-superforms/adapters';
	import { confirmPassword } from '#lib/api/auth.js';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { confirmPasswordSchema } from '#lib/schemas/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import * as Form from '#lib/components/ui/form/index.js';
	import { PasswordInput } from '#lib/components/ui/input/index.js';

	interface Props {
		onConfirmed: () => void | Promise<void>;
		onCancel?: () => void;
		submitLabel?: string;
	}

	let { onConfirmed, onCancel, submitLabel = 'Confirm password' }: Props = $props();

	let formError = $state<string | null>(null);

	const form = superForm(
		defaults(
			{
				password: ''
			},
			zod4Client(confirmPasswordSchema)
		),
		{
			id: 'password-confirm-panel-form',
			SPA: true,
			validators: zod4Client(confirmPasswordSchema),
			resetForm: false,
			onUpdate: async ({ form: updatedForm }) => {
				formError = null;
				if (!updatedForm.valid) {
					return;
				}

				try {
					await confirmPassword({ password: updatedForm.data.password });
					form.reset();
					await onConfirmed();
				} catch (error) {
					formError = applyApiErrors(updatedForm, error, {
						fallbackMessage: 'Unable to confirm password. Try again.'
					});
				}
			}
		}
	);

	const { form: formData, enhance, submitting } = form;
</script>

<div class="flex flex-col gap-4 rounded-xl bg-muted/40 p-4">
	<p class="text-sm text-foreground">Confirm your password to continue.</p>

	{#if formError}
		<Alert variant="destructive">
			<AlertDescription>{formError}</AlertDescription>
		</Alert>
	{/if}

	<form method="POST" class="flex flex-col gap-4" {@attach fromAction(enhance)} novalidate>
		<Form.Field {form} name="password">
			<Form.Control>
				{#snippet children({ props })}
					<Form.Label>Current password</Form.Label>
					<PasswordInput
						{...props}
						autocomplete="current-password"
						bind:value={$formData.password}
					/>
				{/snippet}
			</Form.Control>
			<Form.FieldErrors />
		</Form.Field>

		<div class="flex flex-wrap items-center gap-2">
			<Form.Button disabled={$submitting}>
				{$submitting ? 'Confirming...' : submitLabel}
			</Form.Button>
			{#if onCancel}
				<Button type="button" variant="outline" disabled={$submitting} onclick={onCancel}>
					Cancel
				</Button>
			{/if}
		</div>
	</form>
</div>
