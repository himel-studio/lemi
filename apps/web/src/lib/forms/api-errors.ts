import {
	setError,
	type FormPathLeavesWithErrors,
	type SuperForm,
	type SuperValidated
} from 'sveltekit-superforms';
import { isApiError } from '#lib/api/client.js';

export interface ApplyApiErrorsOptions<T extends Record<string, unknown>> {
	fallbackMessage: string;
	fields?: readonly (keyof T & string)[];
}

function collectErrorEntries<T extends Record<string, unknown>>(
	errors: Record<string, string[]>,
	allowedFields: ReadonlySet<string>
): {
	mapped: Array<[FormPathLeavesWithErrors<T>, string[]]>;
	unmapped: string[];
} {
	const mapped: Array<[FormPathLeavesWithErrors<T>, string[]]> = [];
	const unmapped: string[] = [];

	for (const [field, rawMessages] of Object.entries(errors)) {
		if (!Array.isArray(rawMessages)) {
			continue;
		}
		const messages = rawMessages.filter(
			(item): item is string => typeof item === 'string' && item.trim().length > 0
		);
		if (messages.length === 0) {
			continue;
		}

		if (allowedFields.has(field)) {
			mapped.push([field as FormPathLeavesWithErrors<T>, messages]);
		} else {
			unmapped.push(messages[0]);
		}
	}

	return { mapped, unmapped };
}

export function applyApiErrors<T extends Record<string, unknown>, M, In extends Record<string, unknown>>(
	form: SuperValidated<T, M, In>,
	error: unknown,
	options: ApplyApiErrorsOptions<T>
): string | null {
	if (!isApiError(error)) {
		form.valid = false;
		return options.fallbackMessage;
	}

	const allowedFields = new Set<string>(options.fields ?? Object.keys(form.data));
	const { mapped, unmapped } = collectErrorEntries<T>(error.errors, allowedFields);

	for (const [field, messages] of mapped) {
		setError(form, field, messages);
	}

	if (mapped.length === 0) {
		form.valid = false;
	}

	if (unmapped.length > 0) {
		return unmapped[0];
	}

	if (mapped.length === 0 || error.status !== 422) {
		return error.message;
	}

	return null;
}

export function applyApiErrorsToSuperForm<T extends Record<string, unknown>, M>(
	form: SuperForm<T, M>,
	error: unknown,
	options: ApplyApiErrorsOptions<T> & { fields: readonly (keyof T & string)[] }
): string | null {
	if (!isApiError(error)) {
		return options.fallbackMessage;
	}

	const allowedFields = new Set<string>(options.fields);
	const { mapped, unmapped } = collectErrorEntries<T>(error.errors, allowedFields);

	if (mapped.length > 0) {
		form.errors.update((current) => {
			const next = { ...current } as Record<string, unknown>;
			for (const [field, messages] of mapped) {
				next[field as string] = messages;
			}
			return next as typeof current;
		});
	}

	if (unmapped.length > 0) {
		return unmapped[0];
	}

	if (mapped.length === 0 || error.status !== 422) {
		return error.message;
	}

	return null;
}
