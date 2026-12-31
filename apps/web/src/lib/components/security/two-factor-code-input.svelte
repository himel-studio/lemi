<script lang="ts">
	import { REGEXP_ONLY_DIGITS } from 'bits-ui';
	import type { FieldElementProps } from '@formisch/svelte';
	import * as InputOTP from '#lib/components/ui/input-otp/index.js';
	import { cn } from '#lib/utils.js';

	interface Props {
		id: string;
		fieldProps: FieldElementProps;
		value?: string;
		onValueChange: (value: string) => void;
		onComplete?: (value: string) => void;
		invalid?: boolean;
		describedBy?: string;
		disabled?: boolean;
		class?: string;
	}

	let {
		id,
		fieldProps,
		value = '',
		onValueChange,
		onComplete,
		invalid = false,
		describedBy,
		disabled = false,
		class: className
	}: Props = $props();

	const rootProps = $derived.by(() => {
		const { oninput, onchange, ...rest } = fieldProps;
		void oninput;
		void onchange;
		return rest;
	});

	function sanitizePaste(text: string): string {
		return text.replace(/\D+/g, '');
	}
</script>

<InputOTP.Root
	{...rootProps}
	inputId={id}
	maxlength={6}
	pattern={REGEXP_ONLY_DIGITS}
	pasteTransformer={sanitizePaste}
	{value}
	{onValueChange}
	{onComplete}
	{disabled}
	aria-invalid={invalid || undefined}
	aria-describedby={describedBy}
	class={cn('gap-2', className)}
>
	{#snippet children({ cells })}
		<InputOTP.Group>
			{#each cells.slice(0, 3) as cell, index (index)}
				<InputOTP.Slot {cell} aria-invalid={invalid || undefined} class="size-10 text-base" />
			{/each}
		</InputOTP.Group>
		<InputOTP.Separator class="text-muted-foreground/60" />
		<InputOTP.Group>
			{#each cells.slice(3, 6) as cell, index (index)}
				<InputOTP.Slot {cell} aria-invalid={invalid || undefined} class="size-10 text-base" />
			{/each}
		</InputOTP.Group>
	{/snippet}
</InputOTP.Root>
