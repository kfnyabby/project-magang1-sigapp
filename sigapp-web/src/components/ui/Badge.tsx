import React from 'react';
import { cva, type VariantProps } from 'class-variance-authority';
import { cn } from '@/lib/utils';

export const badgeVariants = cva(
  'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium transition-colors focus:outline-none focus:ring-2 focus:ring-teal focus:ring-offset-2',
  {
    variants: {
      variant: {
        ok: 'bg-badge-ok-bg text-badge-ok-text',
        inap: 'bg-badge-inap-bg text-badge-inap-text',
        bad: 'bg-badge-bad-bg text-badge-bad-text',
        gray: 'bg-badge-gray-bg text-badge-gray-text',
        amb: 'bg-badge-amb-bg text-badge-amb-text',
        blue: 'bg-badge-blue-bg text-badge-blue-text',
      },
      size: {
        default: 'px-2 py-0.5 text-xs',
        sm: 'px-1.5 py-0.2 text-[11px]',
      },
    },
    defaultVariants: {
      variant: 'ok',
      size: 'default',
    },
  }
);

export interface BadgeProps
  extends React.HTMLAttributes<HTMLDivElement>,
    VariantProps<typeof badgeVariants> {}

export const Badge: React.FC<BadgeProps> = ({
  className,
  variant,
  size,
  ...props
}) => {
  return (
    <div
      className={cn(badgeVariants({ variant, size }), className)}
      {...props}
    />
  );
};
