import { defineEnvVars } from '@sveltejs/kit/env';

declare const process: { env?: Record<string, string | undefined> } | undefined;

export const variables = defineEnvVars({
	PUBLIC_API_URL: {
		public: true,
		static: true,
		schema: (value) => {
			const trimmed = value?.trim();
			if (trimmed) {
				return trimmed;
			}
			if (typeof process !== 'undefined' && process?.env?.NODE_ENV === 'production') {
				throw new Error('PUBLIC_API_URL must be configured for production builds.');
			}
			return 'http://localhost:8000';
		}
	}
});
