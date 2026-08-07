"use client";

import * as DropdownMenuPrimitive from "@radix-ui/react-dropdown-menu";
import {
	type ComponentPropsWithoutRef,
	type ElementRef,
	forwardRef,
} from "react";
import { cn } from "../../../helpers/cn";

export const DropdownMenuContent = forwardRef<
	ElementRef<typeof DropdownMenuPrimitive.Content>,
	ComponentPropsWithoutRef<typeof DropdownMenuPrimitive.Content>
>(({ className, sideOffset = 8, ...props }, ref) => {
	return (
		<DropdownMenuPrimitive.Portal>
			<DropdownMenuPrimitive.Content
				ref={ref}
				data-slot="dropdown-menu-content"
				sideOffset={sideOffset}
				collisionPadding={{ top: 24, right: 16, bottom: 24, left: 16 }}
				className={cn(
					"relative z-[100] min-w-[12rem] overflow-hidden rounded-[1.35rem] border p-1.5 shadow-[var(--photon-builder-panel-shadow)] backdrop-blur-2xl duration-200 origin-[--radix-dropdown-menu-content-transform-origin] data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2",
					className,
				)}
				style={{
					borderColor: "var(--photon-builder-border)",
					background:
						"linear-gradient(180deg, var(--photon-builder-panel-solid), var(--photon-builder-panel))",
					color: "var(--photon-builder-text)",
				}}
				{...props}
			/>
		</DropdownMenuPrimitive.Portal>
	);
});

DropdownMenuContent.displayName = DropdownMenuPrimitive.Content.displayName;
