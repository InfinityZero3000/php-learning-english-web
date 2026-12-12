import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { operations } from '@/lib/api';
import { DailyAudits } from './daily-audits';

describe('DailyAudits', () => {
  afterEach(() => { vi.restoreAllMocks(); });

  it('requests only the chosen day and clears old results on date change', async () => {
    const fetchDay = vi.spyOn(operations, 'dailyAudits').mockResolvedValue([
      { id: 'operations-171', action: 'user.locked', occurred_at: '2026-11-15T15:22:09Z' },
    ]);
    render(<DailyAudits />);
    const date = screen.getByLabelText(/Ngày xem/);
    fireEvent.change(date, { target: { value: '2026-11-15' } });
    fireEvent.click(screen.getByText('Xem nhật ký'));
    expect(await screen.findByText('user.locked')).toBeInTheDocument();
    expect(fetchDay).toHaveBeenCalledWith('2026-11-15');
    expect(screen.getByText('22:22:09')).toBeInTheDocument();
    fireEvent.change(date, { target: { value: '2026-11-16' } });
    expect(screen.queryByText('user.locked')).not.toBeInTheDocument();
  });

  it('distinguishes errors from empty results and can retry', async () => {
    vi.spyOn(operations, 'dailyAudits').mockRejectedValueOnce(new Error()).mockResolvedValueOnce([]);
    render(<DailyAudits />);
    fireEvent.click(screen.getByText('Xem nhật ký'));
    expect(await screen.findByText(/Chưa tải được nhật ký/)).toBeInTheDocument();
    fireEvent.click(screen.getByText('Xem nhật ký'));
    expect(await screen.findByText(/Chưa có thao tác/)).toBeInTheDocument();
  });
});
