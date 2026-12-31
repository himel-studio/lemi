import {
	getInput,
	setErrors,
	type FormSchema,
	type FormStore,
	type RequiredPath,
	type ValidPath
} from '@formisch/svelte';
import type * as v from 'valibot';
import { isApiError } from '#lib/api/client.js';

export type FormFieldKey<TSchema extends FormSchema> = keyof v.InferInput<TSchema> & string;

export interface ApplyApiErrorsOptions<TSchema extends FormSchema> {
	fallbackMessage: string;
	fields?: readonly FormFieldKey<TSchema>[];
}

export function applyApiErrors<TSchema extends FormSchema>(
	form: FormStore<TSchema>,
	error: unknown,
	options: ApplyApiErrorsOptions<TSchema>
): string | null {
	if (!isApiError(error)) {
		return options.fallbackMessage;
	}

	const inputRecord = getInput(form);
	const allowedFields = new Set<string>(
		options.fields ?? (inputRecord && typeof inputRecord === 'object' ? Object.keys(inputRecord) : [])
	);
	const unmapped: string[] = [];
	let mappedCount = 0;

	for (const [field, rawMessages] of Object.entries(error.errors)) {
		if (!Array.isArray(rawMessages)) {
			continue;
		}

		const messages = rawMessages
			.filter((item): item is string => typeof item === 'string')
			.map((item) => item.trim())
			.filter((item) => item.length > 0);
		if (messages.length === 0) {
			continue;
		}

		const [first, ...rest] = messages;
		if (allowedFields.has(field)) {
			setErrors<TSchema, RequiredPath>(form, {
				path: [field] as unknown as ValidPath<v.InferInput<TSchema>, RequiredPath>,
				errors: [first, ...rest]
			});
			mappedCount += 1;
		} else {
			unmapped.push(first);
		}
	}

	if (unmapped.length > 0) {
		return unmapped[0];
	}

	if (mappedCount === 0 || error.status !== 422) {
		return error.message;
	}

	return null;
}

export function clearFieldErrors<TSchema extends FormSchema>(
	form: FormStore<TSchema>,
	fields: readonly FormFieldKey<TSchema>[]
): void {
	for (const field of fields) {
		setErrors<TSchema, RequiredPath>(form, {
			path: [field] as unknown as ValidPath<v.InferInput<TSchema>, RequiredPath>,
			errors: null
		});
	}
}
