@forelse ($drawerNotifs as $dn)
    @php
        $dnPrio = strtolower($dn->prioritas);
        $dnPending = $dn->status_konfirmasi === 'pending';
        $dnClass = in_array($dnPrio, ['kritis', 'tinggi']) ? 'nd-item-high' : 'nd-item-medium';
    @endphp
    <article class="nd-item {{ $dnClass }} {{ !$dnPending ? 'nd-item-done' : '' }}"
             data-id="{{ $dn->id }}"
             data-filter="{{ $dnPrio }}"
             data-status="{{ $dnPending ? 'pending' : 'done' }}">
        <div class="nd-item-left">
            @if (in_array($dnPrio, ['kritis', 'tinggi']))
                <i class="bi bi-exclamation-triangle-fill nd-icon-high"></i>
            @else
                <i class="bi bi-info-circle-fill nd-icon-medium"></i>
            @endif
        </div>
        <div class="nd-item-body">
            <div class="nd-item-top">
                <strong class="nd-item-title">{{ $dn->judul }}</strong>
                <span class="nd-item-time">{{ $dn->triggered_at ? $dn->triggered_at->locale('id')->diffForHumans() : 'Baru saja' }}</span>
            </div>
            <p class="nd-item-desc">{{ $dn->pesan }}</p>
            <div class="nd-item-footer">
                <span class="nd-item-device">{{ $dn->jerigen?->nama ?? 'Unit Bioreaktor' }}</span>
                @if ($dnPending)
                    <button type="button" class="nd-btn-confirm" data-nd-confirm data-action="{{ route('notifikasi-wadah.confirm', $dn->id) }}">Konfirmasi</button>
                @else
                    <span class="nd-btn-done"><i class="bi bi-check-circle-fill"></i> Selesai</span>
                @endif
            </div>
        </div>
    </article>
@empty
    <div style="padding: 32px 16px; text-align: center; color: #64748b; font-size: 13px;">
        Tidak ada notifikasi yang cocok.
    </div>
@endforelse
<x-pager :rows="$drawerNotifs" label="Halaman panel notifikasi" />
