<script lang="ts">
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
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
	import { getFieldError, isApiError } from '#lib/api/client.js';
	import { listSessions, revokeOtherSessions, revokeSession } from '#lib/api/sessions.js';
	import { formatDateTime } from '#lib/format.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import type { SessionItem, ValidationErrors } from '#lib/types/auth.js';
	import PasswordConfirmPanel from '#lib/components/security/PasswordConfirmPanel.svelte';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Badge } from '#lib/components/ui/badge/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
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

	let currentPassword = $state('');
	let newPassword = $state('');
	let passwordConfirmation = $state('');
	let passwordSubmitting = $state(false);
	let passwordSuccess = $state<string | null>(null);
	let passwordError = $state<string | null>(null);
	let passwordFieldErrors = $state<ValidationErrors>({});

	const currentPasswordError = $derived(getFieldError(passwordFieldErrors, 'current_password'));
	const newPasswordError = $derived(getFieldError(passwordFieldErrors, 'password'));
	const confirmPasswordError = $derived(
		getFieldError(passwordFieldErrors, 'password_confirmation')
	);

	async function handlePasswordSubmit(event: SubmitEvent) {
		event.preventDefault();
		passwordSubmitting = true;
		passwordSuccess = null;
		passwordError = null;
		passwordFieldErrors = {};

		try {
			const response = await updatePassword({
				current_password: currentPassword,
				password: newPassword,
				password_confirmation: passwordConfirmation
			});
			currentPassword = '';
			newPassword = '';
			passwordConfirmation = '';
			passwordSuccess = response?.message || 'Password updated.';
		} catch (error) {
			if (isApiError(error)) {
				passwordFieldErrors = error.errors;
				const hasFieldErrors = Object.keys(error.errors).length > 0;
				if (!hasFieldErrors || error.status !== 422) {
					passwordError = error.message;
				}
			} else {
				passwordError = 'Unable to update password. Try again.';
			}
		} finally {
			passwordSubmitting = false;
		}
	}

	let twoFactorBusy = $state(false);
	let twoFactorError = $state<string | null>(null);
	let twoFactorNotice = $state<string | null>(null);
	let needsPasswordConfirmation = $state(false);
	let pendingTwoFactorAction = $state<(() => Promise<void>) | null>(null);

	let enrolling = $state(false);
	let qrSvg = $state('');
	let secretKey = $state('');
	let totpCode = $state('');
	let totpFieldErrors = $state<ValidationErrors>({});
	let recoveryCodes = $state<string[] | null>(null);
	let confirmingDisable = $state(false);
	let copiedSecret = $state(false);
	let copiedCodes = $state(false);

	const RECOVERY_CODES_TTL_MS = 60_000;

	let secretCopyTimer: ReturnType<typeof setTimeout> | null = null;
	let codesCopyTimer: ReturnType<typeof setTimeout> | null = null;
	let recoveryCodesTimer: ReturnType<typeof setTimeout> | null = null;

	const totpCodeError = $derived(getFieldError(totpFieldErrors, 'code'));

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
			totpCode = '';
			totpFieldErrors = {};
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
			totpCode = '';
			totpFieldErrors = {};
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

	async function confirmEnrollmentCode(cleanCode: string) {
		twoFactorBusy = true;
		twoFactorError = null;
		twoFactorNotice = null;
		totpFieldErrors = {};

		try {
			await confirmTwoFactor({ code: cleanCode });
			totpCode = '';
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
			if (isApiError(error)) {
				if (error.status === 423) {
					pendingTwoFactorAction = () => confirmEnrollmentCode(cleanCode);
					needsPasswordConfirmation = true;
					return;
				}
				totpFieldErrors = error.errors;
				const hasVisibleFieldError = Boolean(getFieldError(error.errors, 'code'));
				if (!hasVisibleFieldError || error.status !== 422) {
					twoFactorError = error.message;
				}
			} else {
				twoFactorError = 'Unable to confirm code. Try again.';
			}
		} finally {
			twoFactorBusy = false;
		}
	}

	async function handleConfirmEnrollment(event: SubmitEvent) {
		event.preventDefault();
		await confirmEnrollmentCode(totpCode.replace(/\s+/g, ''));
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

<div class="space-y-8">
	<h1 class="text-2xl font-medium tracking-tight text-foreground">Account</h1>

	<Tabs.Root value={activeTab} onValueChange={setTab} class="space-y-6">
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
				<CardContent class="max-w-md space-y-4">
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

					<form class="space-y-4" onsubmit={handlePasswordSubmit} novalidate>
						<div class="space-y-2">
							<Label for="current_password">Current password</Label>
							<Input
								id="current_password"
								name="current_password"
								type="password"
								autocomplete="current-password"
								required
								aria-invalid={Boolean(currentPasswordError)}
								aria-describedby={currentPasswordError ? 'current-password-error' : undefined}
								bind:value={currentPassword}
							/>
							{#if currentPasswordError}
								<p id="current-password-error" class="text-xs text-destructive">
									{currentPasswordError}
								</p>
							{/if}
						</div>

						<div class="space-y-2">
							<Label for="new_password">New password</Label>
							<Input
								id="new_password"
								name="password"
								type="password"
								autocomplete="new-password"
								required
								aria-invalid={Boolean(newPasswordError)}
								aria-describedby={newPasswordError ? 'new-password-hint new-password-error' : 'new-password-hint'}
								bind:value={newPassword}
							/>
							<p id="new-password-hint" class="text-xs text-muted-foreground">
								At least 12 characters, with upper and lower case letters and a number.
							</p>
							{#if newPasswordError}
								<p id="new-password-error" class="text-xs text-destructive">{newPasswordError}</p>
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
								aria-invalid={Boolean(confirmPasswordError)}
								aria-describedby={confirmPasswordError ? 'password-confirmation-error' : undefined}
								bind:value={passwordConfirmation}
							/>
							{#if confirmPasswordError}
								<p id="password-confirmation-error" class="text-xs text-destructive">
									{confirmPasswordError}
								</p>
							{/if}
						</div>

						<Button type="submit" disabled={passwordSubmitting}>
							{passwordSubmitting ? 'Updating...' : 'Update password'}
						</Button>
					</form>
				</CardContent>
			</Card>
		</Tabs.Content>

		<Tabs.Content value="two-factor">
			<Card>
				<CardHeader>
					<CardTitle>Two-factor authentication</CardTitle>
				</CardHeader>
				<CardContent class="max-w-lg space-y-6">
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
							<Button type="button" disabled={twoFactorBusy} onclick={startTwoFactorEnrollment}>
								{twoFactorBusy ? 'Preparing...' : 'Enable two-factor authentication'}
							</Button>
						{:else}
							<div class="space-y-4">
								<p class="text-sm text-muted-foreground">
									Scan this QR code with your authenticator app, or enter the setup key.
								</p>
								{#if qrSvg}
									<div class="inline-block rounded-xl border border-border bg-white p-4">
										<img
											src={`data:image/svg+xml;utf8,${encodeURIComponent(qrSvg)}`}
											alt="Two-factor authentication QR code"
											class="size-48"
										/>
									</div>
								{/if}

								{#if secretKey}
									<div class="space-y-2">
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

								<form class="space-y-4" onsubmit={handleConfirmEnrollment} novalidate>
									<div class="space-y-2">
										<Label for="account-totp-code">Authentication code</Label>
										<Input
											id="account-totp-code"
											name="code"
											type="text"
											inputmode="numeric"
											autocomplete="one-time-code"
											maxlength={12}
											required
											aria-invalid={Boolean(totpCodeError)}
											aria-describedby={totpCodeError ? 'account-totp-code-error' : undefined}
											bind:value={totpCode}
										/>
										{#if totpCodeError}
											<p id="account-totp-code-error" class="text-xs text-destructive">
												{totpCodeError}
											</p>
										{/if}
									</div>

									<div class="flex flex-wrap items-center gap-2">
										<Button type="submit" disabled={twoFactorBusy}>
											{twoFactorBusy ? 'Verifying...' : 'Verify and enable'}
										</Button>
										<Button
											type="button"
											variant="outline"
											disabled={twoFactorBusy}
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

						<div class="space-y-4">
							{#if recoveryCodes === null}
								<Button
									type="button"
									variant="outline"
									disabled={twoFactorBusy}
									onclick={handleShowRecoveryCodes}
								>
									Show recovery codes
								</Button>
							{:else}
								<div class="space-y-3">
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
							<div class="space-y-3 rounded-xl bg-muted/40 p-4">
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
				<CardContent class="space-y-4">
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
						<div class="space-y-3">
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
