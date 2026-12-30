import { apiRequest, type RequestOptions } from '#lib/api/client.js';
import type {
	ConfirmedPasswordStatusResponse,
	LoginResponse,
	MessageResponse,
	TwoFactorQrCodeResponse,
	TwoFactorSecretKeyResponse,
	User
} from '#lib/types/auth.js';

export function fetchCurrentUser(options?: Pick<RequestOptions, 'suppressErrorHandler'>): Promise<User> {
	return apiRequest<User>('/api/user', {
		method: 'GET',
		suppressErrorHandler: options?.suppressErrorHandler
	});
}

export function login(payload: {
	email: string;
	password: string;
	remember?: boolean;
}): Promise<LoginResponse> {
	return apiRequest<LoginResponse>('/api/login', {
		method: 'POST',
		body: payload,
		suppressErrorHandler: true
	});
}

export function twoFactorChallenge(
	payload: { code: string } | { recovery_code: string }
): Promise<User> {
	return apiRequest<User>('/api/two-factor-challenge', {
		method: 'POST',
		body: payload,
		suppressErrorHandler: true
	});
}

export function logout(): Promise<void> {
	return apiRequest<void>('/api/logout', {
		method: 'POST',
		suppressErrorHandler: true
	});
}

export function forgotPassword(payload: { email: string }): Promise<MessageResponse> {
	return apiRequest<MessageResponse>('/api/forgot-password', {
		method: 'POST',
		body: payload,
		suppressErrorHandler: true
	});
}

export function resetPassword(payload: {
	token: string;
	email: string;
	password: string;
	password_confirmation: string;
}): Promise<MessageResponse> {
	return apiRequest<MessageResponse>('/api/reset-password', {
		method: 'POST',
		body: payload,
		suppressErrorHandler: true
	});
}

export function updatePassword(payload: {
	current_password: string;
	password: string;
	password_confirmation: string;
}): Promise<MessageResponse> {
	return apiRequest<MessageResponse>('/api/user/password', {
		method: 'PUT',
		body: payload
	});
}

export function getConfirmedPasswordStatus(): Promise<ConfirmedPasswordStatusResponse> {
	return apiRequest<ConfirmedPasswordStatusResponse>('/api/user/confirmed-password-status', {
		method: 'GET'
	});
}

export function confirmPassword(payload: { password: string }): Promise<void> {
	return apiRequest<void>('/api/user/confirm-password', {
		method: 'POST',
		body: payload
	});
}

export function enableTwoFactor(): Promise<void> {
	return apiRequest<void>('/api/user/two-factor-authentication', {
		method: 'POST'
	});
}

export function getTwoFactorQrCode(): Promise<TwoFactorQrCodeResponse> {
	return apiRequest<TwoFactorQrCodeResponse>('/api/user/two-factor-qr-code', {
		method: 'GET'
	});
}

export function getTwoFactorSecretKey(): Promise<TwoFactorSecretKeyResponse> {
	return apiRequest<TwoFactorSecretKeyResponse>('/api/user/two-factor-secret-key', {
		method: 'GET'
	});
}

export function confirmTwoFactor(payload: { code: string }): Promise<void> {
	return apiRequest<void>('/api/user/confirmed-two-factor-authentication', {
		method: 'POST',
		body: payload
	});
}

export function getTwoFactorRecoveryCodes(): Promise<string[]> {
	return apiRequest<string[]>('/api/user/two-factor-recovery-codes', {
		method: 'GET'
	});
}

export function regenerateTwoFactorRecoveryCodes(): Promise<void> {
	return apiRequest<void>('/api/user/two-factor-recovery-codes', {
		method: 'POST'
	});
}

export function disableTwoFactor(): Promise<void> {
	return apiRequest<void>('/api/user/two-factor-authentication', {
		method: 'DELETE'
	});
}
