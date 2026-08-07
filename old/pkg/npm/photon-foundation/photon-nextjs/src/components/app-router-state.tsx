"use client";

type AppRouterStateProps = {
	title: string;
	description: string;
	actionLabel?: string;
	onAction?: () => void;
};

export const AppRouterState = ({
	title,
	description,
	actionLabel,
	onAction,
}: AppRouterStateProps) => {
	return (
		<div className="relative min-h-screen overflow-hidden bg-[#040816] text-white">
			<div className="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_top_left,rgba(34,211,238,0.14),transparent_24%),radial-gradient(circle_at_82%_14%,rgba(248,113,113,0.1),transparent_24%),linear-gradient(180deg,#040816_0%,#071220_42%,#040816_100%)]" />
			<div className="relative z-10 mx-auto flex min-h-screen max-w-4xl items-center px-6 py-16 sm:px-8">
				<div className="w-full rounded-[40px] border border-white/10 bg-[radial-gradient(circle_at_top_left,rgba(34,211,238,0.08),transparent_42%),linear-gradient(180deg,rgba(8,17,30,0.95),rgba(5,11,20,0.99))] p-8 shadow-[0_30px_100px_rgba(0,0,0,0.32)] sm:p-10">
					<div className="text-[11px] uppercase tracking-[0.32em] text-cyan-100/62">
						Application state
					</div>
					<h1 className="mt-4 text-3xl font-semibold tracking-[-0.05em] text-white sm:text-5xl">
						{title}
					</h1>
					<p className="mt-5 max-w-2xl text-base leading-8 text-slate-300">
						{description}
					</p>
					{actionLabel && onAction ? (
						<button
							type="button"
							onClick={onAction}
							className="mt-8 inline-flex items-center rounded-full border border-cyan-300/18 bg-cyan-300/12 px-5 py-3 text-sm font-semibold text-cyan-100 transition hover:bg-cyan-300/18"
						>
							{actionLabel}
						</button>
					) : null}
				</div>
			</div>
		</div>
	);
};
