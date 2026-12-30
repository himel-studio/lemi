import { PUBLIC_API_URL } from '$app/env/public';
import type { ValidationErrors } from '#lib/types/auth.js';

const API_BASE_URL = PUBLIC_API_URL.replace(/\/+$/, '');
const MUTATING_METHODS = new Set(['POST', 'PUT', 'PATCH', 'DELETE']);
const MAX_RESPONSE_BYTES = 1_048_576;

export class ApiError extends Error {
	readonly status: number;
	readonly code: string | null;
	readonly errors: ValidationErrors;

	constructor(
		message: string,
		status: number,
		code: string | null = null,
		errors: ValidationErrors = {}
	) {
		super(message);
		this.name = 'ApiError';
		this.status = status;
		this.code = code;
		this.errors = errors;
	}
}

export type ApiErrorHandler = (error: ApiError, path: string) => void;

export interface RequestOptions {
	method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
	body?: unknown;
	suppressErrorHandler?: boolean;
	signal?: AbortSignal;
}

let globalErrorHandler: ApiErrorHandler | null = null;

export function setApiErrorHandler(handler: ApiErrorHandler | null): void {
	globalErrorHandler = handler;
}

function getCookie(name: string): string | null {
	if (typeof document === 'undefined') {
		return null;
	}

	const prefix = `${name}=`;
	const parts = document.cookie.split(';');
	for (const part of parts) {
		const trimmed = part.trim();
		if (trimmed.startsWith(prefix)) {
			const raw = trimmed.slice(prefix.length);
			try {
				return decodeURIComponent(raw);
			} catch {
				return raw;
			}
		}
	}

	return null;
}

export async function ensureCsrfCookie(): Promise<void> {
	let response: Response;
	try {
		response = await fetch(`${API_BASE_URL}/sanctum/csrf-cookie`, {
			method: 'GET',
			credentials: 'include',
			headers: {
				Accept: 'application/json',
				'X-Requested-With': 'XMLHttpRequest'
			}
		});
	} catch {
		throw new ApiError('Unable to reach the server. Try again.', 0);
	}

	void response.body?.cancel();

	if (!response.ok) {
		throw new ApiError('Unable to initialize security token.', response.status);
	}
}

async function readBoundedBytes(response: Response): Promise<Uint8Array> {
	if (!response.body) {
		const buffer = await response.arrayBuffer();
		if (buffer.byteLength > MAX_RESPONSE_BYTES) {
			throw new ApiError(
				'Response exceeded the maximum allowed size.',
				response.status || 413,
				'response_too_large'
			);
		}
		return new Uint8Array(buffer);
	}

	const reader = response.body.getReader();
	const chunks: Uint8Array[] = [];
	let totalBytes = 0;

	try {
		while (true) {
			const { done, value } = await reader.read();
			if (done) {
				break;
			}
			if (!value) {
				continue;
			}
			totalBytes += value.byteLength;
			if (totalBytes > MAX_RESPONSE_BYTES) {
				await reader.cancel();
				throw new ApiError(
					'Response exceeded the maximum allowed size.',
					response.status || 413,
					'response_too_large'
				);
			}
			chunks.push(value);
		}
	} finally {
		reader.releaseLock();
	}

	const combined = new Uint8Array(totalBytes);
	let offset = 0;
	for (const chunk of chunks) {
		combined.set(chunk, offset);
		offset += chunk.byteLength;
	}
	return combined;
}

async function parseJsonSafe(response: Response): Promise<unknown> {
	if (response.status === 204) {
		void response.body?.cancel();
		return undefined;
	}

	const bytes = await readBoundedBytes(response);
	if (bytes.byteLength === 0) {
		return undefined;
	}

	const text = new TextDecoder().decode(bytes);
	if (!text) {
		return undefined;
	}

	try {
		return JSON.parse(text);
	} catch {
		return undefined;
	}
}

function buildError(status: number, payload: unknown): ApiError {
	const record =
		payload && typeof payload === 'object' ? (payload as Record<string, unknown>) : null;
	const code = typeof record?.code === 'string' ? record.code : null;
	const errors =
		record?.errors && typeof record.errors === 'object'
			? (record.errors as ValidationErrors)
			: {};

	let message = typeof record?.message === 'string' ? record.message : '';
	if (!message) {
		if (status === 429) {
			message = 'Too many attempts. Wait a moment and try again.';
		} else if (status === 401) {
			message = 'Your session has expired. Sign in again.';
		} else if (status === 403) {
			message = 'You do not have permission to perform this action.';
		} else {
			message = 'Something went wrong. Try again.';
		}
	}

	return new ApiError(message, status, code, errors);
}

export function getFieldError(errors: ValidationErrors | null | undefined, field: string): string | null {
	if (!errors) {
		return null;
	}
	const list = errors[field];
	return Array.isArray(list) && list.length > 0 ? list[0] : null;
}

export function isApiError(error: unknown): error is ApiError {
	return error instanceof ApiError;
}

export async function apiRequest<T>(
	path: string,
	options: RequestOptions = {},
	retriedCsrf = false
): Promise<T> {
	const method = options.method ?? 'GET';
	const isMutating = MUTATING_METHODS.has(method);

	if (isMutating && !getCookie('XSRF-TOKEN')) {
		await ensureCsrfCookie();
	}

	const headers: Record<string, string> = {
		Accept: 'application/json',
		'X-Requested-With': 'XMLHttpRequest'
	};

	const xsrfToken = getCookie('XSRF-TOKEN');
	if (xsrfToken) {
		headers['X-XSRF-TOKEN'] = xsrfToken;
	}

	let serializedBody: string | undefined;
	if (options.body !== undefined) {
		headers['Content-Type'] = 'application/json';
		serializedBody = JSON.stringify(options.body);
	}

	let response: Response;
	try {
		response = await fetch(`${API_BASE_URL}${path}`, {
			method,
			credentials: 'include',
			headers,
			body: serializedBody,
			signal: options.signal
		});
	} catch {
		throw new ApiError('Unable to reach the server. Try again.', 0);
	}

	if (response.status === 419 && isMutating && !retriedCsrf) {
		void response.body?.cancel();
		await ensureCsrfCookie();
		return apiRequest<T>(path, options, true);
	}

	const payload = await parseJsonSafe(response);

	if (!response.ok) {
		const apiError = buildError(response.status, payload);
		if (!options.suppressErrorHandler && globalErrorHandler) {
			globalErrorHandler(apiError, path);
		}
		throw apiError;
	}

	return payload as T;
}

export function buildQueryString(params: Record<string, string | number | undefined | null>): string {
	const searchParams = new URLSearchParams();
	for (const [key, value] of Object.entries(params)) {
		if (value !== undefined && value !== null && value !== '') {
			searchParams.set(key, String(value));
		}
	}
	const encoded = searchParams.toString();
	return encoded ? `?${encoded}` : '';
}
