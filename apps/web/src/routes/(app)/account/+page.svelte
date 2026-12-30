<script lang="ts">
	import { fromAction } from 'svelte/attachments';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { defaults, superForm, type SuperValidated } from 'sveltekit-superforms';
	import { zod4Client } from 'sveltekit-superforms/adapters';
	import {
		confirmTwoFactor,
		disableTwoFactor,
		enableTwoFactor,
		getTwoFactorQrCode,
		getTwoFactorRecoveryCodes,
		getTwoFactorSecretKey,
		regenerateTwoFactorRecoveryCodes,
		updatePassword
	} from '#lib/api/auth.js';
	import { isApiError } from '#lib/api/client.js';
	import { listSessions, revokeOtherSessions, revokeSession } from '#lib/api/sessions.js';
	import { formatDateTime } from '#lib/format.js';
	import { applyApiErrors, applyApiErrorsToSuperForm } from '#lib/forms/api-errors.js';
	import {
		changePasswordSchema,
		confirmTwoFactorSchema,
		type ConfirmTwoFactorFormValues
	} from '#lib/schemas/auth.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import type { SessionItem } from '#lib/types/auth.js';
	import PasswordConfirmPanel from '#lib/components/security/PasswordConfirmPanel.svelte';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Badge } from '#lib/components/ui/badge/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import * as Form from '#lib/components/ui/form/index.js';
	import { Input, PasswordInput } from '#lib/components/ui/input/index.js';
	import { Separator } from '#lib/components/ui/separator/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';
	import * as Table from '#lib/components/ui/table/index.js';
	import * as Tabs from '#lib/components/ui/tabs/index.js';

	type AccountTab = 'password' | 'two-factor' | 'sessions';

	const VALID_TABS = new Set<AccountTab>(['password', 'two-factor', 'sessions']);

	const activeTab = $derived.by<AccountTab>(() => {
		const param = page.url.searchParams.get('tab');
		if (param && VALID_TABS.has(param as AccountTab)) {
			return param as AccountTab;
		}
		return 'password';
	});

	function setTab(nextTab: string) {
		if (!VALID_TABS.has(nextTab as AccountTab) || nextTab === activeTab) {
			return;
		}
		const url = new URL(page.url.href);
		url.searchParams.set('tab', nextTab);
		void goto(`${url.pathname}${url.search}`, {
			replace: true,
			reset: false
		});
	}

	let passwordSuccess = $state<string | null>(null);
	let passwordError = $state<string | null>(null);

	const passwordForm = superForm(
		defaults(
			{
				current_password: '',
				password: '',
				password_confirmation: ''
			},
			zod4Client(changePasswordSchema)
		),
		{
			id: 'account-change-password-form',
			SPA: true,
			validators: zod4Client(changePasswordSchema),
			resetForm: false,
			onUpdate: async ({ form: updatedForm }) => {
				passwordSuccess = null;
				passwordError = null;
				if (!updatedForm.valid) {
					return;
				}

				try {
					const response = await updatePassword({
						current_password: updatedForm.data.current_password,
						password: updatedForm.data.password,
						password_confirmation: updatedForm.data.password_confirmation
					});
					passwordForm.reset();
					passwordSuccess = response?.message || 'Password updated.';
				} catch (error) {
					passwordError = applyApiErrors(updatedForm, error, {
						fallbackMessage: 'Unable to update password. Try again.'
					});
				}
			}
		}
	);

	const {
		form: passwordFormData,
		enhance: passwordEnhance,
		submitting: passwordSubmitting
	} = passwordForm;

	let twoFactorBusy = $state(false);
	let twoFactorError = $state<string | null>(null);
	let twoFactorNotice = $state<string | null>(null);
	let needsPasswordConfirmation = $state(false);
	let pendingTwoFactorAction = $state<(() => Promise<void>) | null>(null);

	let enrolling = $state(false);
	let qrSvg = $state('');
	let secretKey = $state('');
	let recoveryCodes = $state<string[] | null>(null);
	let confirmingDisable = $state(false);
	let copiedSecret = $state(false);
	let copiedCodes = $state(false);

	const RECOVERY_CODES_TTL_MS = 60_000;

	let secretCopyTimer: ReturnType<typeof setTimeout> | null = null;
	let codesCopyTimer: ReturnType<typeof setTimeout> | null = null;
	let recoveryCodesTimer: ReturnType<typeof setTimeout> | null = null;

	const totpForm = superForm(
		defaults(
			{
				code: ''
			},
			zod4Client(confirmTwoFactorSchema)
		),
		{
			id: 'account-confirm-two-factor-form',
			SPA: true,
			validators: zod4Client(confirmTwoFactorSchema),
			resetForm: false,
			onUpdate: async ({ form: updatedForm }) => {
				twoFactorError = null;
				twoFactorNotice = null;
				if (!updatedForm.valid) {
					return;
				}

				await confirmEnrollmentCode(updatedForm.data.code.replace(/\s+/g, ''), updatedForm);
			}
		}
	);

	const {
		form: totpFormData,
		enhance: totpEnhance,
		submitting: totpSubmitting
	} = totpForm;

	function clearRecoveryCodes() {
		if (recoveryCodesTimer) {
			clearTimeout(recoveryCodesTimer);
			recoveryCodesTimer = null;
		}
		if (codesCopyTimer) {
			clearTimeout(codesCopyTimer);
			codesCopyTimer = null;
		}
		recoveryCodes = null;
		copiedCodes = false;
	}

	$effect(() => {
		if (activeTab !== 'two-factor' && recoveryCodes !== null) {
			clearRecoveryCodes();
		}
	});

	$effect(() => {
		const currentCodes = recoveryCodes;
		if (recoveryCodesTimer) {
			clearTimeout(recoveryCodesTimer);
			recoveryCodesTimer = null;
		}
		if (currentCodes === null) {
			return;
		}
		recoveryCodesTimer = setTimeout(() => {
			clearRecoveryCodes();
		}, RECOVERY_CODES_TTL_MS);

		return () => {
			if (recoveryCodesTimer) {
				clearTimeout(recoveryCodesTimer);
				recoveryCodesTimer = null;
			}
		};
	});

	$effect(() => {
		return () => {
			if (secretCopyTimer) {
				clearTimeout(secretCopyTimer);
				secretCopyTimer = null;
			}
			clearRecoveryCodes();
		};
	});

	async function runWithPasswordConfirm(action: () => Promise<void>) {
		twoFactorBusy = true;
		twoFactorError = null;
		twoFactorNotice = null;
		try {
			await action();
		} catch (error) {
			if (isApiError(error) && error.status === 423) {
				pendingTwoFactorAction = () => runWithPasswordConfirm(action);
				needsPasswordConfirmation = true;
				return;
			}
			twoFactorError = isApiError(error) ? error.message : 'Unable to complete request.';
		} finally {
			twoFactorBusy = false;
		}
	}

	async function handleTwoFactorPasswordConfirmed() {
		needsPasswordConfirmation = false;
		const nextAction = pendingTwoFactorAction;
		pendingTwoFactorAction = null;
		if (nextAction) {
			await nextAction();
		}
	}

	function cancelPasswordConfirm() {
		needsPasswordConfirmation = false;
		pendingTwoFactorAction = null;
	}

	function startTwoFactorEnrollment() {
		void runWithPasswordConfirm(async () => {
			await enableTwoFactor();
			const [qr, secret] = await Promise.all([
				getTwoFactorQrCode(),
				getTwoFactorSecretKey()
			]);
			qrSvg = qr.svg;
			secretKey = secret.secretKey;
			totpForm.reset();
			enrolling = true;
		});
	}

	async function cancelEnrollment() {
		twoFactorBusy = true;
		twoFactorError = null;
		twoFactorNotice = null;
		try {
			await disableTwoFactor();
			enrolling = false;
			qrSvg = '';
			secretKey = '';
			totpForm.reset();
		} catch (error) {
			if (isApiError(error) && error.status === 423) {
				pendingTwoFactorAction = cancelEnrollment;
				needsPasswordConfirmation = true;
				return;
			}
			twoFactorError = isApiError(error)
				? error.message
				: 'Unable to cancel setup. Try again.';
		} finally {
			twoFactorBusy = false;
		}
	}

	async function confirmEnrollmentCode(
		cleanCode: string,
		updatedForm?: SuperValidated<ConfirmTwoFactorFormValues>
	) {
		twoFactorBusy = true;
		twoFactorError = null;
		twoFactorNotice = null;
		if (!updatedForm) {
			totpForm.errors.clear();
		}

		try {
			await confirmTwoFactor({ code: cleanCode });
			totpForm.reset();
			enrolling = false;
			qrSvg = '';
			secretKey = '';
			await auth.refreshUser();
			twoFactorNotice = 'Two-factor authentication is now enabled.';
			try {
				recoveryCodes = await getTwoFactorRecoveryCodes();
			} catch {
				clearRecoveryCodes();
			}
		} catch (error) {
			if (isApiError(error) && error.status === 423) {
				pendingTwoFactorAction = () => confirmEnrollmentCode(cleanCode);
				needsPasswordConfirmation = true;
				return;
			}

			if (updatedForm) {
				twoFactorError = applyApiErrors(updatedForm, error, {
					fallbackMessage: 'Unable to confirm code. Try again.'
				});
			} else {
				twoFactorError = applyApiErrorsToSuperForm(totpForm, error, {
					fallbackMessage: 'Unable to confirm code. Try again.',
					fields: ['code']
				});
			}
		} finally {
			twoFactorBusy = false;
		}
	}

	function handleShowRecoveryCodes() {
		void runWithPasswordConfirm(async () => {
			recoveryCodes = await getTwoFactorRecoveryCodes();
		});
	}

	function handleRegenerateRecoveryCodes() {
		void runWithPasswordConfirm(async () => {
			await regenerateTwoFactorRecoveryCodes();
			recoveryCodes = await getTwoFactorRecoveryCodes();
			twoFactorNotice = 'Recovery codes regenerated.';
		});
	}

	function handleConfirmDisableTwoFactor() {
		void runWithPasswordConfirm(async () => {
			await disableTwoFactor();
			confirmingDisable = false;
			clearRecoveryCodes();
			await auth.refreshUser();
			twoFactorNotice = 'Two-factor authentication has been disabled.';
		});
	}

	async function copyText(text: string, target: 'secret' | 'codes') {
		if (typeof navigator === 'undefined' || !navigator.clipboard) {
			return;
		}
		try {
			await navigator.clipboard.writeText(text);
			if (target === 'secret') {
				if (secretCopyTimer) {
					clearTimeout(secretCopyTimer);
				}
				copiedSecret = true;
				secretCopyTimer = setTimeout(() => {
					copiedSecret = false;
					secretCopyTimer = null;
				}, 2000);
			} else {
				if (codesCopyTimer) {
					clearTimeout(codesCopyTimer);
				}
				copiedCodes = true;
				codesCopyTimer = setTimeout(() => {
					copiedCodes = false;
					codesCopyTimer = null;
				}, 2000);
			}
		} catch {
			return;
		}
	}

	let sessions = $state<SessionItem[]>([]);
	let sessionsLoading = $state(false);
	let sessionsLoaded = $state(false);
	let sessionsError = $state<string | null>(null);
	let revokingSessionId = $state<string | null>(null);
	let revokingOthers = $state(false);
	let confirmingRevokeOthers = $state(false);

	const otherSessionsCount = $derived(sessions.filter((item) => !item.is_current).length);

	$effect(() => {
		if (activeTab !== 'sessions') {
			return;
		}
		let cancelled = false;
		sessionsLoading = true;
		sessionsError = null;

		listSessions()
			.then((data) => {
				if (!cancelled) {
					sessions = data;
				}
			})
			.catch((error) => {
				if (!cancelled) {
					sessionsError = isApiError(error) ? error.message : 'Unable to load sessions.';
				}
			})
			.finally(() => {
				if (!cancelled) {
					sessionsLoading = false;
					sessionsLoaded = true;
				}
			});

		return () => {
			cancelled = true;
		};
	});

	async function handleRevokeSession(sessionId: string) {
		revokingSessionId = sessionId;
		sessionsError = null;
		try {
			await revokeSession(sessionId);
			sessions = sessions.filter((item) => item.id !== sessionId);
		} catch (error) {
			sessionsError = isApiError(error) ? error.message : 'Unable to revoke session.';
		} finally {
			revokingSessionId = null;
		}
	}

	async function handleRevokeOtherSessions() {
		revokingOthers = true;
		sessionsError = null;
		try {
			await revokeOtherSessions();
			confirmingRevokeOthers = false;
			sessions = sessions.filter((item) => item.is_current);
		} catch (error) {
			sessionsError = isApiError(error)
				? error.message
				: 'Unable to sign out other sessions.';
		} finally {
			revokingOthers = false;
		}
	}
</script>

<svelte:head>
	<title>Account</title>
</svelte:head>

<div class="flex flex-col gap-8">
	<h1 class="text-2xl font-medium tracking-tight text-foreground">Account</h1>

	<Tabs.Root value={activeTab} onValueChange={setTab} class="flex flex-col gap-6">
		<Tabs.List>
			<Tabs.Trigger value="password">Password</Tabs.Trigger>
			<Tabs.Trigger value="two-factor">Two-factor</Tabs.Trigger>
			<Tabs.Trigger value="sessions">Sessions</Tabs.Trigger>
		</Tabs.List>

		<Tabs.Content value="password">
			<Card>
				<CardHeader>
					<CardTitle>Change password</CardTitle>
				</CardHeader>
				<CardContent class="flex max-w-md flex-col gap-4">
					{#if passwordSuccess}
						<Alert>
							<AlertDescription>{passwordSuccess}</AlertDescription>
						</Alert>
					{/if}

					{#if passwordError}
						<Alert variant="destructive">
							<AlertDescription>{passwordError}</AlertDescription>
						</Alert>
					{/if}

					<form method="POST" class="flex flex-col gap-4" {@attach fromAction(passwordEnhance)} novalidate>
						<Form.Field form={passwordForm} name="current_password">
							<Form.Control>
								{#snippet children({ props })}
									<Form.Label>Current password</Form.Label>
									<PasswordInput
										{...props}
										autocomplete="current-password"
										bind:value={$passwordFormData.current_password}
									/>
								{/snippet}
							</Form.Control>
							<Form.FieldErrors />
						</Form.Field>

						<Form.Field form={passwordForm} name="password">
							<Form.Control>
								{#snippet children({ props })}
									<Form.Label>New password</Form.Label>
									<PasswordInput
										{...props}
										autocomplete="new-password"
										bind:value={$passwordFormData.password}
									/>
								{/snippet}
							</Form.Control>
							<Form.Description>
								At least 12 characters, with upper and lower case letters and a number.
							</Form.Description>
							<Form.FieldErrors />
						</Form.Field>

						<Form.Field form={passwordForm} name="password_confirmation">
							<Form.Control>
								{#snippet children({ props })}
									<Form.Label>Confirm password</Form.Label>
									<PasswordInput
										{...props}
										autocomplete="new-password"
										bind:value={$passwordFormData.password_confirmation}
									/>
								{/snippet}
							</Form.Control>
							<Form.FieldErrors />
						</Form.Field>

						<div>
							<Form.Button disabled={$passwordSubmitting}>
								{$passwordSubmitting ? 'Updating...' : 'Update password'}
							</Form.Button>
						</div>
					</form>
				</CardContent>
			</Card>
		</Tabs.Content>

		<Tabs.Content value="two-factor">
			<Card>
				<CardHeader>
					<CardTitle>Two-factor authentication</CardTitle>
				</CardHeader>
				<CardContent class="flex max-w-lg flex-col gap-6">
					{#if twoFactorNotice}
						<Alert>
							<AlertDescription>{twoFactorNotice}</AlertDescription>
						</Alert>
					{/if}

					{#if twoFactorError}
						<Alert variant="destructive">
							<AlertDescription>{twoFactorError}</AlertDescription>
						</Alert>
					{/if}

					{#if needsPasswordConfirmation}
						<PasswordConfirmPanel
							onConfirmed={handleTwoFactorPasswordConfirmed}
							onCancel={cancelPasswordConfirm}
						/>
					{:else if !auth.user?.two_factor_enabled}
						{#if !enrolling}
							<p class="text-sm text-muted-foreground">
								Require a verification code from an authenticator app when you sign in.
							</p>
							<div>
								<Button type="button" disabled={twoFactorBusy} onclick={startTwoFactorEnrollment}>
									{twoFactorBusy ? 'Preparing...' : 'Enable two-factor authentication'}
								</Button>
							</div>
						{:else}
							<div class="flex flex-col gap-4">
								<p class="text-sm text-muted-foreground">
									Scan this QR code with your authenticator app, or enter the setup key.
								</p>
								{#if qrSvg}
									<div class="inline-block w-fit rounded-xl border border-border bg-white p-4">
										<img
											src={`data:image/svg+xml;utf8,${encodeURIComponent(qrSvg)}`}
											alt="Two-factor authentication QR code"
											class="size-48"
										/>
									</div>
								{/if}

								{#if secretKey}
									<div class="flex flex-col gap-2">
										<p class="text-sm font-medium text-foreground">Setup key</p>
										<div class="flex flex-wrap items-center gap-2">
											<code class="rounded-lg bg-muted px-3 py-1.5 font-mono text-sm text-foreground break-all">
												{secretKey}
											</code>
											<Button
												type="button"
												variant="outline"
												size="sm"
												onclick={() => copyText(secretKey, 'secret')}
											>
												{copiedSecret ? 'Copied' : 'Copy key'}
											</Button>
										</div>
									</div>
								{/if}

								<form method="POST" class="flex flex-col gap-4" {@attach fromAction(totpEnhance)} novalidate>
									<Form.Field form={totpForm} name="code">
										<Form.Control>
											{#snippet children({ props })}
												<Form.Label>Authentication code</Form.Label>
												<Input
													{...props}
													type="text"
													inputmode="numeric"
													autocomplete="one-time-code"
													maxlength={12}
													bind:value={$totpFormData.code}
												/>
											{/snippet}
										</Form.Control>
										<Form.FieldErrors />
									</Form.Field>

									<div class="flex flex-wrap items-center gap-2">
										<Form.Button disabled={twoFactorBusy || $totpSubmitting}>
											{twoFactorBusy || $totpSubmitting ? 'Verifying...' : 'Verify and enable'}
										</Form.Button>
										<Button
											type="button"
											variant="outline"
											disabled={twoFactorBusy || $totpSubmitting}
											onclick={cancelEnrollment}
										>
											Cancel
										</Button>
									</div>
								</form>
							</div>
						{/if}
					{:else}
						<p class="text-sm text-foreground">
							Two-factor authentication is enabled on your account.
						</p>

						<div class="flex flex-col gap-4">
							{#if recoveryCodes === null}
								<div>
									<Button
										type="button"
										variant="outline"
										disabled={twoFactorBusy}
										onclick={handleShowRecoveryCodes}
									>
										Show recovery codes
									</Button>
								</div>
							{:else}
								<div class="flex flex-col gap-3">
									<p class="text-sm font-medium text-foreground">Recovery codes</p>
									<div class="grid grid-cols-1 gap-2 rounded-xl bg-muted/50 p-4 font-mono text-sm sm:grid-cols-2">
										{#each recoveryCodes as recoveryCode (recoveryCode)}
											<span>{recoveryCode}</span>
										{/each}
									</div>
									<div class="flex flex-wrap items-center gap-2">
										<Button
											type="button"
											variant="outline"
											size="sm"
											onclick={() => copyText(recoveryCodes?.join('\n') ?? '', 'codes')}
										>
											{copiedCodes ? 'Copied' : 'Copy codes'}
										</Button>
										<Button
											type="button"
											variant="outline"
											size="sm"
											disabled={twoFactorBusy}
											onclick={handleRegenerateRecoveryCodes}
										>
											Regenerate codes
										</Button>
										<Button
											type="button"
											variant="ghost"
											size="sm"
											onclick={clearRecoveryCodes}
										>
											Hide codes
										</Button>
									</div>
								</div>
							{/if}
						</div>

						<Separator />

						{#if auth.isAdmin}
							<p class="text-sm text-muted-foreground">
								Two-factor authentication is required for admin accounts and cannot be disabled.
							</p>
						{:else if confirmingDisable}
							<div class="flex flex-col gap-3 rounded-xl bg-muted/40 p-4">
								<p class="text-sm text-foreground">
									Disabling two-factor authentication removes authenticator verification from your sign-in.
								</p>
								<div class="flex flex-wrap items-center gap-2">
									<Button
										type="button"
										variant="destructive"
										size="sm"
										disabled={twoFactorBusy}
										onclick={handleConfirmDisableTwoFactor}
									>
										{twoFactorBusy ? 'Disabling...' : 'Disable two-factor'}
									</Button>
									<Button
										type="button"
										variant="outline"
										size="sm"
										disabled={twoFactorBusy}
										onclick={() => {
											confirmingDisable = false;
										}}
									>
										Cancel
									</Button>
								</div>
							</div>
						{:else}
							<div>
								<Button
									type="button"
									variant="destructive"
									disabled={twoFactorBusy}
									onclick={() => {
										confirmingDisable = true;
									}}
								>
									Disable two-factor authentication
								</Button>
							</div>
						{/if}
					{/if}
				</CardContent>
			</Card>
		</Tabs.Content>

		<Tabs.Content value="sessions">
			<Card>
				<CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
					<CardTitle>Active sessions</CardTitle>
					{#if otherSessionsCount > 0 && !confirmingRevokeOthers}
						<Button
							type="button"
							variant="outline"
							size="sm"
							onclick={() => {
								confirmingRevokeOthers = true;
							}}
						>
							Sign out other sessions
						</Button>
					{/if}
				</CardHeader>
				<CardContent class="flex flex-col gap-4">
					{#if confirmingRevokeOthers}
						<div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-muted/40 p-4">
							<p class="text-sm text-foreground">
								Sign out all other active sessions on your account?
							</p>
							<div class="flex items-center gap-2">
								<Button
									type="button"
									variant="destructive"
									size="sm"
									disabled={revokingOthers}
									onclick={handleRevokeOtherSessions}
								>
									{revokingOthers ? 'Signing out...' : 'Sign out others'}
								</Button>
								<Button
									type="button"
									variant="outline"
									size="sm"
									disabled={revokingOthers}
									onclick={() => {
										confirmingRevokeOthers = false;
									}}
								>
									Cancel
								</Button>
							</div>
						</div>
					{/if}

					{#if sessionsError}
						<Alert variant="destructive">
							<AlertDescription>{sessionsError}</AlertDescription>
						</Alert>
					{/if}

					{#if sessionsLoading && !sessionsLoaded}
						<div class="flex flex-col gap-3">
							<Skeleton class="h-10 w-full" />
							<Skeleton class="h-10 w-full" />
							<Skeleton class="h-10 w-full" />
						</div>
					{:else if sessionsLoaded && sessions.length === 0}
						<p class="text-sm text-muted-foreground">No active sessions.</p>
					{:else}
						<div class="overflow-x-auto">
							<Table.Root>
								<Table.Header>
									<Table.Row>
										<Table.Head>Device</Table.Head>
										<Table.Head>IP address</Table.Head>
										<Table.Head>Last active</Table.Head>
										<Table.Head class="text-right">Actions</Table.Head>
									</Table.Row>
								</Table.Header>
								<Table.Body>
									{#each sessions as session (session.id)}
										<Table.Row>
											<Table.Cell class="font-medium">
												<div class="flex items-center gap-2">
													<span>{session.device || 'Unknown device'}</span>
													{#if session.is_current}
														<Badge variant="outline">Current</Badge>
													{/if}
												</div>
											</Table.Cell>
											<Table.Cell class="font-mono text-xs text-muted-foreground">
												{session.ip_address || '—'}
											</Table.Cell>
											<Table.Cell class="text-muted-foreground tabular-nums">
												{formatDateTime(session.last_activity)}
											</Table.Cell>
											<Table.Cell class="text-right">
												{#if !session.is_current}
													<Button
														type="button"
														variant="outline"
														size="sm"
														disabled={revokingSessionId === session.id}
														onclick={() => handleRevokeSession(session.id)}
													>
														{revokingSessionId === session.id ? 'Revoking...' : 'Revoke'}
													</Button>
												{/if}
											</Table.Cell>
										</Table.Row>
									{/each}
								</Table.Body>
							</Table.Root>
						</div>
					{/if}
				</CardContent>
			</Card>
		</Tabs.Content>
	</Tabs.Root>
</div>
