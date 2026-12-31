<script lang="ts">
	import { cn } from '#lib/utils.js';
	import type { SVGAttributes } from 'svelte/elements';

	let { class: className, ...restProps }: SVGAttributes<SVGSVGElement> = $props();
</script>

<svg
	xmlns="http://www.w3.org/2000/svg"
	viewBox="0 0 24 24"
	fill="currentColor"
	aria-hidden="true"
	class={cn('size-5 shrink-0', className)}
	{...restProps}
>
	<path
		fill-rule="evenodd"
		clip-rule="evenodd"
		d="M7 2H17A5 5 0 0 1 22 7V17A5 5 0 0 1 17 22H7A5 5 0 0 1 2 17V7A5 5 0 0 1 7 2ZM8 6V18H17V15H11V6H8Z"
	/>
</svg>
