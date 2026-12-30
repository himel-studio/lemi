<script lang="ts">
	import { HugeiconsIcon } from '@hugeicons/svelte';
	import { ViewIcon, ViewOffSlashIcon } from '@hugeicons/core-free-icons';
	import { cn, type WithElementRef } from '#lib/utils.js';
	import type { HTMLInputAttributes } from 'svelte/elements';
	import Input from './input.svelte';

	type Props = WithElementRef<Omit<HTMLInputAttributes, 'type' | 'files'>>;

	let {
		ref = $bindable(null),
		value = $bindable(),
		class: className,
		disabled,
		...restProps
	}: Props = $props();

	let visible = $state(false);
</script>

<div class="relative">
	<Input
		bind:ref
		bind:value
		type={visible ? 'text' : 'password'}
		{disabled}
		class={cn('pr-10 [&::-ms-clear]:hidden [&::-ms-reveal]:hidden', className)}
		{...restProps}
	/>
	<button
		type="button"
		{disabled}
		aria-label={visible ? 'Hide password' : 'Show password'}
		aria-pressed={visible}
		class="text-muted-foreground hover:text-foreground focus-visible:text-foreground focus-visible:ring-ring/50 absolute top-1/2 right-1.5 inline-flex size-7 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full outline-none transition-colors duration-150 focus-visible:ring-[3px] disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50"
		onclick={() => {
			visible = !visible;
		}}
	>
		<HugeiconsIcon
			icon={ViewIcon}
			altIcon={ViewOffSlashIcon}
			showAlt={visible}
			strokeWidth={2}
			class="size-4"
			aria-hidden="true"
		/>
	</button>
</div>
