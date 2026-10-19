import { useEffect, useRef } from 'react';

interface UseDialogAccessibilityOptions {
  isOpen: boolean;
  onClose: () => void;
  dialogRef?: React.RefObject<HTMLElement | null>;
}

/**
 * Hook to support WCAG accessibility standards on dialogs/drawers:
 * 1. Closes on 'Escape' key press.
 * 2. Restores focus to the trigger button when the dialog/drawer closes.
 * 3. Focuses the first interactive element or dialog container when opened.
 */
export function useDialogAccessibility({
  isOpen,
  onClose,
  dialogRef,
}: UseDialogAccessibilityOptions) {
  const triggerRef = useRef<HTMLElement | null>(null);

  useEffect(() => {
    if (!isOpen) return;

    // Save active element that triggered the dialog
    triggerRef.current = document.activeElement as HTMLElement | null;

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.stopPropagation();
        onClose();
      }
    };

    window.addEventListener('keydown', handleKeyDown);

    // Auto-focus container or first focusable element
    const timer = setTimeout(() => {
      if (dialogRef?.current) {
        const focusable = dialogRef.current.querySelector<HTMLElement>(
          'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
        );
        focusable?.focus();
      }
    }, 50);

    return () => {
      clearTimeout(timer);
      window.removeEventListener('keydown', handleKeyDown);

      // Return focus to trigger element when dialog closes
      if (triggerRef.current && typeof triggerRef.current.focus === 'function') {
        triggerRef.current.focus();
      }
    };
  }, [isOpen, onClose, dialogRef]);
}
