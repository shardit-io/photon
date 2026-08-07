<style>
    .publication-ai-workspace {
        --ai-primary-200: var(--primary-200);
        --ai-primary-300: var(--primary-300);
        --ai-primary-400: var(--primary-400);
        --ai-primary-500: var(--primary-500);
        --ai-primary-600: var(--primary-600);
    }

    .publication-ai-workspace .ai-input:focus {
        border-color: var(--ai-primary-400);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--ai-primary-400) 18%, transparent);
    }

    .publication-ai-workspace .ai-hero {
        background:
            radial-gradient(circle at top left, color-mix(in srgb, var(--ai-primary-500) 14%, transparent), transparent 34%),
            radial-gradient(circle at top right, rgba(16, 185, 129, 0.12), transparent 28%);
    }

    .publication-ai-workspace .ai-primary-badge {
        border: 1px solid color-mix(in srgb, var(--ai-primary-500) 28%, transparent);
        background: color-mix(in srgb, var(--ai-primary-500) 9%, transparent);
        color: color-mix(in srgb, var(--ai-primary-600) 85%, black);
    }

    .dark .publication-ai-workspace .ai-primary-badge {
        border-color: color-mix(in srgb, var(--ai-primary-400) 28%, transparent);
        background: color-mix(in srgb, var(--ai-primary-400) 12%, transparent);
        color: var(--ai-primary-300);
    }

    .publication-ai-workspace .ai-primary-ring {
        border-color: color-mix(in srgb, var(--ai-primary-500) 18%, transparent);
        box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--ai-primary-500) 10%, transparent);
    }

    .publication-ai-workspace .ai-progress-track {
        background: color-mix(in srgb, var(--ai-primary-500) 10%, transparent);
    }

    .publication-ai-workspace .ai-progress-fill {
        background: linear-gradient(90deg, var(--ai-primary-600), var(--ai-primary-400));
    }

    .publication-ai-workspace .ai-grab {
        cursor: grab;
    }

    .publication-ai-workspace .ai-grab:active {
        cursor: grabbing;
    }

    .publication-ai-workspace .ai-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        border-radius: 0.9rem;
        padding: 0.625rem 0.95rem;
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1;
        transition: 150ms ease;
        border: 1px solid transparent;
    }

    .publication-ai-workspace .ai-btn:disabled {
        opacity: 0.6;
        cursor: default;
    }

    .publication-ai-workspace .ai-btn-primary {
        background: var(--ai-primary-500);
        color: white;
    }

    .publication-ai-workspace .ai-btn-primary:hover:not(:disabled) {
        background: var(--ai-primary-600);
    }

    .publication-ai-workspace .ai-btn-muted {
        background: rgba(255, 255, 255, 0.72);
        color: rgb(63 63 70);
        border-color: rgb(212 212 216 / 0.9);
    }

    .dark .publication-ai-workspace .ai-btn-muted {
        background: rgba(255, 255, 255, 0.05);
        color: rgb(228 228 231);
        border-color: rgb(255 255 255 / 0.12);
    }

    .publication-ai-workspace .ai-btn-warning {
        background: rgb(245 158 11);
        color: white;
    }

    .publication-ai-workspace .ai-btn-success {
        background: rgb(34 197 94);
        color: white;
    }

    .publication-ai-workspace .ai-btn-sm {
        padding: 0.55rem 0.8rem;
        font-size: 0.8125rem;
    }
</style>
