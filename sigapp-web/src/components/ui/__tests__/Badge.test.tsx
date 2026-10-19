import { describe, it, expect } from 'vitest';
import { render, screen } from '@testing-library/react';
import { Badge } from '../Badge';

describe('Badge Component', () => {
  it('merender badge dengan varian ok secara default', () => {
    render(<Badge>Valid</Badge>);
    const el = screen.getByText('Valid');
    expect(el).toBeInTheDocument();
    expect(el).toHaveClass('bg-badge-ok-bg');
    expect(el).toHaveClass('text-badge-ok-text');
  });

  it('merender semua varian token desain: inap, bad, gray, amb, blue', () => {
    const { rerender } = render(<Badge variant="inap">Rawat Inap</Badge>);
    let el = screen.getByText('Rawat Inap');
    expect(el).toHaveClass('bg-badge-inap-bg', 'text-badge-inap-text');

    rerender(<Badge variant="bad">Tidak Valid</Badge>);
    el = screen.getByText('Tidak Valid');
    expect(el).toHaveClass('bg-badge-bad-bg', 'text-badge-bad-text');

    rerender(<Badge variant="gray">Digabung</Badge>);
    el = screen.getByText('Digabung');
    expect(el).toHaveClass('bg-badge-gray-bg', 'text-badge-gray-text');

    rerender(<Badge variant="amb">Belum Selesai</Badge>);
    el = screen.getByText('Belum Selesai');
    expect(el).toHaveClass('bg-badge-amb-bg', 'text-badge-amb-text');

    rerender(<Badge variant="blue">Utama</Badge>);
    el = screen.getByText('Utama');
    expect(el).toHaveClass('bg-badge-blue-bg', 'text-badge-blue-text');
  });
});
