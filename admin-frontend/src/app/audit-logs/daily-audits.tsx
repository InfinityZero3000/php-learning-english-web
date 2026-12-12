'use client';

import { useRef, useState } from 'react';
import { DataPanel, StateNotice } from '@/components/AdminDataView';
import { operations, type DailyAudit } from '@/lib/api';

const zone = 'Asia/Ho_Chi_Minh';

export function DailyAudits() {
  const [date, setDate] = useState(() => new Intl.DateTimeFormat('sv-SE', { timeZone: zone }).format(new Date()));
  const [items, setItems] = useState<DailyAudit[]>();
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const sequence = useRef(0);

  async function load() {
    const id = ++sequence.current;
    setLoading(true);
    setError('');
    setItems(undefined);
    try {
      const result = await operations.dailyAudits(date);
      if (sequence.current === id) setItems(result);
    } catch {
      if (sequence.current === id) setError('Chưa tải được nhật ký ngày này. Bạn vẫn có thể tìm trong toàn bộ nhật ký bên dưới.');
    } finally {
      if (sequence.current === id) setLoading(false);
    }
  }

  return <DataPanel title="Nhật ký theo ngày">
    <form className="flex flex-wrap items-end gap-3" onSubmit={event => { event.preventDefault(); void load(); }}>
      <label className="text-sm font-bold text-[#3e4850]">Ngày xem (giờ Việt Nam)
        <input className="mt-1 block rounded-xl border-2 border-[#bdc8d2] px-3 py-2"
          required type="date" value={date} onChange={event => {
            sequence.current++;
            setDate(event.target.value);
            setLoading(false);
            setItems(undefined);
            setError('');
          }} />
      </label>
      <button className="rounded-xl bg-[#006590] px-5 py-2.5 font-bold text-white disabled:opacity-50"
        disabled={!date || loading}>{loading ? 'Đang tải…' : 'Xem nhật ký'}</button>
    </form>
    <p className="mt-3 text-sm text-[#45596a]">Tối đa 50 thao tác mới nhất trong ngày. Dữ liệu cập nhật mỗi 5 phút.</p>
    <div aria-live="polite" className="mt-3">
      {error && <StateNotice state="error" message={error} retry={load} />}
      {items && (items.length === 0 ? <p>Chưa có thao tác nào trong ngày đã chọn.</p> :
        <div className="max-h-80 overflow-auto">
          <table className="w-full text-left">
            <thead className="sticky top-0 bg-slate-50"><tr>
              <th className="p-3">Giờ</th><th className="p-3">Thao tác</th><th className="p-3">Mã sự kiện</th>
            </tr></thead>
            <tbody>{items.map(item => <tr key={item.id} className="border-t">
              <td className="p-3 tabular-nums"><time dateTime={item.occurred_at}>
                {new Date(item.occurred_at).toLocaleTimeString('vi-VN', { timeZone: zone, hour12: false })}
              </time></td>
              <td className="p-3 font-bold text-[#006590]">{item.action}</td>
              <td className="p-3">{item.id}</td>
            </tr>)}</tbody>
          </table>
        </div>)}
    </div>
  </DataPanel>;
}
