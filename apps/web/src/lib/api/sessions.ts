import { apiRequest } from '#lib/api/client.js';
import type { SessionItem } from '#lib/types/auth.js';

export async function listSessions(): Promise<SessionItem[]> {
	const response = await apiRequest<{ data: SessionItem[] }>('/api/sessions', {
		method: 'GET'
	});
	return response.data;
}

export function revokeSession(sessionId: string): Promise<void> {
	return apiRequest<void>(`/api/sessions/${encodeURIComponent(sessionId)}`, {
		method: 'DELETE'
	});
}

export function revokeOtherSessions(): Promise<void> {
	return apiRequest<void>('/api/sessions', {
		method: 'DELETE'
	});
}

export async function listUserSessions(userId: number): Promise<SessionItem[]> {
	const response = await apiRequest<{ data: SessionItem[] }>(`/api/users/${userId}/sessions`, {
		method: 'GET'
	});
	return response.data;
}

export function revokeUserSession(userId: number, sessionId: string): Promise<void> {
	return apiRequest<void>(
		`/api/users/${userId}/sessions/${encodeURIComponent(sessionId)}`,
		{
			method: 'DELETE'
		}
	);
}

export function revokeAllUserSessions(userId: number): Promise<void> {
	return apiRequest<void>(`/api/users/${userId}/sessions`, {
		method: 'DELETE'
	});
}
