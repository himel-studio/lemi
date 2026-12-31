<script lang="ts">
	import { cn, type WithElementRef, type WithoutChildren } from "#lib/utils.js";
	import type { HTMLAttributes } from "svelte/elements";

	let {
		ref = $bindable(null),
		class: className,
		...restProps
	}: WithoutChildren<WithElementRef<HTMLAttributes<HTMLDivElement>>> = $props();
</script>

<div
	bind:this={ref}
	data-slot="skeleton"
	aria-hidden="true"
	class={cn(
		"relative overflow-hidden rounded-md bg-foreground/[0.06] dark:bg-foreground/[0.08] before:pointer-events-none before:absolute before:inset-0 before:-translate-x-full before:bg-linear-to-r before:from-transparent before:via-foreground/[0.06] before:to-transparent motion-safe:before:animate-[skeleton-shimmer_1.6s_ease-in-out_infinite] motion-reduce:before:hidden dark:before:via-foreground/[0.08]",
		className
	)}
	{...restProps}
></div>
