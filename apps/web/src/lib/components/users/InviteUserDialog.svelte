<script lang="ts">
	import { fromAction } from 'svelte/attachments';
	import { defaults, superForm } from 'sveltekit-superforms';
	import { zod4Client } from 'sveltekit-superforms/adapters';
	import { createInvitation } from '#lib/api/invitations.js';
	import { formatRole } from '#lib/format.js';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { inviteUserSchema, type InviteUserFormValues } from '#lib/schemas/auth.js';
	import type { UserInvitation } from '#lib/types/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import * as Dialog from '#lib/components/ui/dialog/index.js';
	import * as Form from '#lib/components/ui/form/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import * as Select from '#lib/components/ui/select/index.js';

	interface Props {
		open: boolean;
		onOpenChange: (open: boolean) => void;
		onCreated: (invitation: UserInvitation) => void;
	}

	let { open, onOpenChange, onCreated }: Props = $props();

	let formError = $state<string | null>(null);

	const initialData: InviteUserFormValues = {
		name: '',
		email: '',
		role: 'user'
	};

	const form = superForm(defaults(initialData, zod4Client(inviteUserSchema)), {
		id: 'invite-user-dialog-form',
		SPA: true,
		validators: zod4Client(inviteUserSchema),
		resetForm: false,
		onUpdate: async ({ form: updatedForm }) => {
			formError = null;
			if (!updatedForm.valid) {
				return;
			}

			try {
				const trimmedName = updatedForm.data.name.trim();
				const invitation = await createInvitation({
					name: trimmedName || undefined,
					email: updatedForm.data.email.trim(),
					role: updatedForm.data.role
				});
				onCreated(invitation);
				onOpenChange(false);
			} catch (error) {
				formError = applyApiErrors(updatedForm, error, {
					fallbackMessage: 'Unable to send invitation. Try again.'
				});
			}
		}
	});

	const { form: formData, enhance, submitting } = form;

	$effect(() => {
		if (open) {
			formError = null;
			form.errors.clear();
		} else {
			form.reset({
				data: {
					name: '',
					email: '',
					role: 'user'
				}
			});
			formError = null;
		}
	});

	function handleOpenChange(nextOpen: boolean) {
		if ($submitting && !nextOpen) {
			return;
		}
		onOpenChange(nextOpen);
	}
</script>

<Dialog.Root {open} onOpenChange={handleOpenChange}>
	<Dialog.Content
		escapeKeydownBehavior={$submitting ? 'ignore' : 'close'}
		interactOutsideBehavior={$submitting ? 'ignore' : 'close'}
		showCloseButton={!$submitting}
	>
		<Dialog.Header>
			<Dialog.Title>Invite user</Dialog.Title>
		</Dialog.Header>

		{#if formError}
			<Alert variant="destructive">
				<AlertDescription>{formError}</AlertDescription>
			</Alert>
		{/if}

		<form method="POST" class="flex flex-col gap-4" {@attach fromAction(enhance)} novalidate>
			<Form.Field {form} name="name">
				<Form.Control>
					{#snippet children({ props })}
						<Form.Label>Name (optional)</Form.Label>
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

			<Form.Field {form} name="email">
				<Form.Control>
					{#snippet children({ props })}
						<Form.Label>Email</Form.Label>
						<Input
							{...props}
							type="email"
							autocomplete="email"
							bind:value={$formData.email}
						/>
					{/snippet}
				</Form.Control>
				<Form.FieldErrors />
			</Form.Field>

			<Form.Field {form} name="role">
				<Form.Control>
					{#snippet children({ props })}
						<Form.Label>Role</Form.Label>
						<Select.Root type="single" name={props.name} bind:value={$formData.role}>
							<Select.Trigger {...props} class="w-full">
								<span>{formatRole($formData.role)}</span>
							</Select.Trigger>
							<Select.Content>
								<Select.Group>
									<Select.Item value="user" label="User" />
									<Select.Item value="staff" label="Staff" />
									<Select.Item value="admin" label="Admin" />
								</Select.Group>
							</Select.Content>
						</Select.Root>
					{/snippet}
				</Form.Control>
				<Form.FieldErrors />
			</Form.Field>

			<Dialog.Footer>
				<Button
					type="button"
					variant="outline"
					disabled={$submitting}
					onclick={() => handleOpenChange(false)}
				>
					Cancel
				</Button>
				<Form.Button disabled={$submitting}>
					{$submitting ? 'Sending...' : 'Send invitation'}
				</Form.Button>
			</Dialog.Footer>
		</form>
	</Dialog.Content>
</Dialog.Root>
