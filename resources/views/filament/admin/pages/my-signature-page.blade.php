<x-filament-panels::page>
    @php
        $state = $this->pageState;
    @endphp

    <style>
        .sig-page {
            --sig-surface: #ffffff;
            --sig-subtle: #f8fafc;
            --sig-border: #e2e8f0;
            --sig-border-sub: #f1f5f9;
            --sig-text: #0f172a;
            --sig-text-sec: #475569;
            --sig-text-muted: #64748b;
            --sig-blue: #2563eb;
            --sig-blue-hover: #1d4ed8;
            --sig-blue-bg: #eff6ff;
            --sig-blue-fg: #1d4ed8;
            --sig-emerald-bg: #ecfdf5;
            --sig-emerald-fg: #047857;
            --sig-rose-bg: #fef2f2;
            --sig-rose-fg: #b91c1c;

            display: grid;
            grid-template-columns: 1.35fr 1fr;
            gap: 16px;
            color: var(--sig-text);
            align-items: start;
        }

        .dark .sig-page {
            --sig-surface: #18181b;
            --sig-subtle: rgba(255, 255, 255, 0.03);
            --sig-border: rgba(255, 255, 255, 0.09);
            --sig-border-sub: rgba(255, 255, 255, 0.06);
            --sig-text: #f8fafc;
            --sig-text-sec: #cbd5e1;
            --sig-text-muted: #a1a1aa;
            --sig-blue: #60a5fa;
            --sig-blue-hover: #3b82f6;
            --sig-blue-bg: rgba(59, 130, 246, 0.14);
            --sig-blue-fg: #93c5fd;
            --sig-emerald-bg: rgba(16, 185, 129, 0.14);
            --sig-emerald-fg: #6ee7b7;
            --sig-rose-bg: rgba(244, 63, 94, 0.14);
            --sig-rose-fg: #fda4af;
        }

        .sig-card {
            background: var(--sig-surface);
            border: 1px solid var(--sig-border);
            border-radius: 12px;
            padding: 18px 20px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .sig-card-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--sig-border-sub);
        }

        .sig-card-title {
            font-size: 14.5px;
            font-weight: 600;
            color: var(--sig-text);
        }

        .sig-card-sub {
            margin-top: 2px;
            font-size: 12px;
            color: var(--sig-text-muted);
        }

        .sig-seg {
            display: inline-flex;
            padding: 3px;
            border-radius: 8px;
            background: var(--sig-subtle);
            border: 1px solid var(--sig-border);
            gap: 3px;
            width: fit-content;
            max-width: 100%;
        }

        .sig-seg-btn {
            padding: 7px 14px;
            border-radius: 8px;
            border: none;
            background: transparent;
            color: var(--sig-text-sec);
            font-size: 12.5px;
            font-weight: 500;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .sig-seg-btn:hover {
            color: var(--sig-text);
        }

        .sig-seg-btn:focus-visible,
        .sig-btn:focus-visible {
            outline: 2px solid var(--sig-blue);
            outline-offset: 2px;
        }

        .sig-seg-btn.is-active {
            background: #2563eb;
            color: #ffffff;
            font-weight: 600;
        }

        .sig-field {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .sig-field label {
            font-size: 12.5px;
            font-weight: 500;
            color: var(--sig-text-sec);
        }

        .sig-input {
            width: 100%;
            box-sizing: border-box;
            border: 1px solid var(--sig-border);
            background: var(--sig-subtle);
            color: var(--sig-text);
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 13px;
            font-weight: 500;
        }

        .sig-input:focus-visible {
            outline: 2px solid var(--sig-blue);
            outline-offset: 2px;
            border-color: var(--sig-blue);
        }

        .sig-pad-frame {
            border: 1px dashed var(--sig-border);
            border-radius: 12px;
            background: #ffffff;
            padding: 8px;
            position: relative;
        }

        .sig-canvas {
            display: block;
            width: 100%;
            height: 210px;
            touch-action: none;
            cursor: crosshair;
            border-radius: 8px;
        }

        .sig-pad-hint {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
            font-size: 12.5px;
            color: #64748b;
        }

        .sig-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .sig-btn-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .sig-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 600;
            border: 1px solid var(--sig-border);
            background: var(--sig-subtle);
            color: var(--sig-text);
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .sig-btn:hover {
            border-color: var(--sig-blue);
        }

        .sig-btn:active {
            opacity: 0.88;
        }

        .sig-btn:disabled {
            opacity: 0.48;
            cursor: not-allowed;
        }

        .sig-btn.is-primary {
            background: #2563eb;
            border-color: #2563eb;
            color: #ffffff;
        }

        .sig-btn.is-primary:hover {
            background: #1d4ed8;
            border-color: #1d4ed8;
        }

        .sig-btn.is-danger {
            background: var(--sig-rose-bg);
            border-color: transparent;
            color: var(--sig-rose-fg);
        }

        .sig-pill {
            display: inline-flex;
            align-items: center;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 600;
        }

        .sig-pill-emerald { background: var(--sig-emerald-bg); color: var(--sig-emerald-fg); }
        .sig-pill-blue { background: var(--sig-blue-bg); color: var(--sig-blue-fg); }

        .sig-upload-box {
            border: 1px dashed var(--sig-border);
            border-radius: 12px;
            background: var(--sig-subtle);
            padding: 18px 16px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        /* Realistic white PDF preview box */
        .sig-pdf-sheet {
            background: #ffffff;
            color: #0f172a;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 20px;
            display: flex;
            justify-content: center;
        }

        .sig-pdf-box {
            width: 220px;
            min-height: 112px;
            border: 1.5px solid #0f172a;
            padding: 8px 10px;
            text-align: center;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            font-family: Arial, Helvetica, sans-serif;
        }

        .sig-pdf-title {
            font-size: 11px;
            font-weight: 600;
            color: #0f172a;
        }

        .sig-pdf-company {
            font-size: 9.5px;
            color: #334155;
            margin-top: 1px;
        }

        .sig-pdf-img-wrap {
            min-height: 46px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 4px 0;
        }

        .sig-pdf-img-wrap img {
            max-height: 44px;
            max-width: 170px;
            width: auto;
            height: auto;
        }

        .sig-pdf-name {
            font-size: 10.5px;
            font-weight: 600;
            color: #0f172a;
        }

        .sig-pdf-meta {
            font-size: 8.5px;
            color: #475569;
            margin-top: 2px;
        }

        .sig-doc-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .sig-note {
            font-size: 12px;
            color: var(--sig-text-muted);
            line-height: 1.45;
        }

        @media (max-width: 1024px) {
            .sig-page {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .sig-seg-btn,
            .sig-btn {
                min-height: 44px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .sig-seg-btn,
            .sig-btn {
                transition: none;
            }
        }
    </style>

    <div class="sig-page">
        {{-- Panel Kiri: Editor TTD (Canvas / Upload) --}}
        <div class="sig-card">
            <div class="sig-card-head">
                <div>
                    <div class="sig-card-title">Pengaturan Tanda Tangan</div>
                    <div class="sig-card-sub">Pilih cara membuat TTD: coret langsung di layar atau unggah file gambar PNG/JPG.</div>
                </div>
                <div class="sig-seg" role="group" aria-label="Metode Input Tanda Tangan">
                    <button
                        type="button"
                        aria-pressed="{{ $this->inputMode === 'canvas' ? 'true' : 'false' }}"
                        wire:click="setInputMode('canvas')"
                        class="sig-seg-btn {{ $this->inputMode === 'canvas' ? 'is-active' : '' }}"
                    >
                        Tanda Tangan di Layar
                    </button>
                    <button
                        type="button"
                        aria-pressed="{{ $this->inputMode === 'upload' ? 'true' : 'false' }}"
                        wire:click="setInputMode('upload')"
                        class="sig-seg-btn {{ $this->inputMode === 'upload' ? 'is-active' : '' }}"
                    >
                        Upload PNG / JPG
                    </button>
                </div>
            </div>

            <div class="sig-field">
                <label for="sig-title-input">Jabatan pada Dokumen (Opsional)</label>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <input
                        id="sig-title-input"
                        type="text"
                        wire:model.defer="signatureTitle"
                        placeholder="Contoh: Direktur, Marketing Manager, Finance Manager"
                        class="sig-input"
                        style="flex: 1 1 220px;"
                    />
                    <button type="button" wire:click="saveTitleOnly" class="sig-btn">
                        Simpan Jabatan
                    </button>
                </div>
            </div>

            @if($this->inputMode === 'canvas')
                <div
                    x-data="{
                        drawing: false,
                        hasInk: false,
                        strokeWidth: 2.4,
                        strokes: [],
                        currentStroke: [],
                        ctx: null,
                        init() {
                            this.$nextTick(() => this.setupCanvas());
                        },
                        setupCanvas() {
                            const canvas = this.$refs.pad;
                            if (!canvas) return;
                            const dpr = Math.max(window.devicePixelRatio || 1, 1);
                            const rect = canvas.getBoundingClientRect();
                            canvas.width = Math.max(rect.width, 320) * dpr;
                            canvas.height = 210 * dpr;
                            this.ctx = canvas.getContext('2d');
                            this.ctx.scale(dpr, dpr);
                            this.ctx.lineCap = 'round';
                            this.ctx.lineJoin = 'round';
                            this.redraw();
                        },
                        pointFromEvent(e) {
                            const rect = this.$refs.pad.getBoundingClientRect();
                            return { x: e.clientX - rect.left, y: e.clientY - rect.top };
                        },
                        startDraw(e) {
                            if (e.button !== undefined && e.button !== 0) return;
                            this.$refs.pad.setPointerCapture(e.pointerId);
                            this.drawing = true;
                            const pt = this.pointFromEvent(e);
                            this.currentStroke = { width: this.strokeWidth, points: [pt] };
                            this.strokes.push(this.currentStroke);
                            this.hasInk = true;
                            this.drawSegment(pt, pt, this.strokeWidth);
                        },
                        moveDraw(e) {
                            if (!this.drawing || !this.currentStroke) return;
                            const pt = this.pointFromEvent(e);
                            const pts = this.currentStroke.points;
                            const prev = pts[pts.length - 1];
                            pts.push(pt);
                            this.drawSegment(prev, pt, this.currentStroke.width);
                        },
                        endDraw() {
                            this.drawing = false;
                            this.currentStroke = null;
                        },
                        drawSegment(a, b, width) {
                            if (!this.ctx) return;
                            this.ctx.strokeStyle = '#0f172a';
                            this.ctx.lineWidth = width;
                            this.ctx.beginPath();
                            this.ctx.moveTo(a.x, a.y);
                            this.ctx.lineTo(b.x, b.y);
                            this.ctx.stroke();
                        },
                        redraw() {
                            if (!this.ctx || !this.$refs.pad) return;
                            const rect = this.$refs.pad.getBoundingClientRect();
                            this.ctx.clearRect(0, 0, Math.max(rect.width, 320), 210);
                            for (const stroke of this.strokes) {
                                for (let i = 0; i < stroke.points.length; i++) {
                                    const p1 = stroke.points[Math.max(0, i - 1)];
                                    const p2 = stroke.points[i];
                                    this.drawSegment(p1, p2, stroke.width);
                                }
                            }
                            this.hasInk = this.strokes.length > 0;
                        },
                        undo() {
                            this.strokes.pop();
                            this.redraw();
                        },
                        clearPad() {
                            this.strokes = [];
                            this.redraw();
                        },
                        submitPad() {
                            if (!this.hasInk) {
                                $wire.saveCanvasSignature('');
                                return;
                            }
                            const dataUrl = this.$refs.pad.toDataURL('image/png');
                            $wire.saveCanvasSignature(dataUrl);
                        }
                    }"
                    x-on:resize.window.debounce.200ms="setupCanvas()"
                    style="display: flex; flex-direction: column; gap: 12px;"
                >
                    <div class="sig-pad-frame">
                        <canvas
                            x-ref="pad"
                            width="640"
                            height="210"
                            class="sig-canvas"
                            aria-label="Area tanda tangan digital"
                            x-on:pointerdown="startDraw($event)"
                            x-on:pointermove="moveDraw($event)"
                            x-on:pointerup="endDraw()"
                            x-on:pointercancel="endDraw()"
                        ></canvas>
                        <div class="sig-pad-hint" x-show="!hasInk">
                            Tanda tangan di sini menggunakan mouse, trackpad, atau layar sentuh
                        </div>
                    </div>

                    <div class="sig-toolbar">
                        <div class="sig-btn-group">
                            <button type="button" class="sig-btn" x-on:click="undo()" x-bind:disabled="!hasInk">
                                Undo
                            </button>
                            <button type="button" class="sig-btn" x-on:click="clearPad()" x-bind:disabled="!hasInk">
                                Bersihkan
                            </button>
                            <label for="sig-stroke-select" style="font-size: 12px; color: var(--sig-text-muted); margin-left: 4px;">
                                Tebal pena:
                            </label>
                            <select
                                id="sig-stroke-select"
                                x-model.number="strokeWidth"
                                class="sig-input"
                                style="width: auto; padding: 6px 10px; font-size: 12px;"
                            >
                                <option value="1.8">Tipis</option>
                                <option value="2.4">Sedang</option>
                                <option value="3.4">Tebal</option>
                            </select>
                        </div>

                        <div class="sig-btn-group">
                            @if($state['has_signature'])
                                <button
                                    type="button"
                                    wire:click="deleteSignature"
                                    wire:confirm="Hapus tanda tangan aktif dari profil Anda? Dokumen historis yang sudah disetujui tetap menyimpan TTD lama."
                                    class="sig-btn is-danger"
                                >
                                    Hapus TTD
                                </button>
                            @endif
                            <button type="button" class="sig-btn is-primary" x-on:click="submitPad()" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="saveCanvasSignature">Simpan Tanda Tangan</span>
                                <span wire:loading wire:target="saveCanvasSignature">Menyimpan...</span>
                            </button>
                        </div>
                    </div>
                </div>
            @else
                <div class="sig-upload-box">
                    <div class="sig-field">
                        <label for="sig-file-input">Pilih File Gambar Tanda Tangan (PNG transparan disarankan, maks. 2 MB)</label>
                        <input
                            id="sig-file-input"
                            type="file"
                            wire:model="uploadedSignature"
                            accept="image/png,image/jpeg,image/webp"
                            class="sig-input"
                        />
                        @error('uploadedSignature')
                            <span style="font-size: 12px; color: var(--sig-rose-fg);">{{ $message }}</span>
                        @enderror
                    </div>

                    <div wire:loading wire:target="uploadedSignature" role="status" class="sig-note">
                        Mengunggah pratinjau gambar...
                    </div>

                    <div class="sig-toolbar">
                        <span class="sig-note">Gunakan latar belakang putih bersih atau PNG transparan agar rapi saat dicetak ke PDF.</span>
                        <div class="sig-btn-group">
                            @if($state['has_signature'])
                                <button
                                    type="button"
                                    wire:click="deleteSignature"
                                    wire:confirm="Hapus tanda tangan aktif dari profil Anda?"
                                    class="sig-btn is-danger"
                                >
                                    Hapus TTD
                                </button>
                            @endif
                            <button
                                type="button"
                                wire:click="saveUploadedSignature"
                                wire:loading.attr="disabled"
                                class="sig-btn is-primary"
                            >
                                <span wire:loading.remove wire:target="saveUploadedSignature">Simpan File TTD</span>
                                <span wire:loading wire:target="saveUploadedSignature">Menyimpan...</span>
                            </button>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Panel Kanan: Pratinjau Kotak TTD PDF & Ringkasan Akses --}}
        <div class="sig-card">
            <div class="sig-card-head">
                <div>
                    <div class="sig-card-title">Pratinjau pada Dokumen PDF</div>
                    <div class="sig-card-sub">
                        @if($state['has_signature'] && $state['updated_at'])
                            Diperbarui {{ $state['updated_at'] }}
                        @else
                            Belum ada tanda tangan tersimpan
                        @endif
                    </div>
                </div>
                @if($state['has_signature'])
                    <span class="sig-pill sig-pill-emerald">TTD Aktif</span>
                @else
                    <span class="sig-pill sig-pill-blue">Belum Diatur</span>
                @endif
            </div>

            <div class="sig-pdf-sheet">
                <div class="sig-pdf-box">
                    <div>
                        <div class="sig-pdf-title">Diketahui</div>
                        <div class="sig-pdf-company">PT. Teknografi Tri Cawanaska</div>
                    </div>
                    <div class="sig-pdf-img-wrap">
                        @if($state['has_signature'] && $state['data_uri'])
                            <img src="{{ $state['data_uri'] }}" alt="Pratinjau tanda tangan {{ $state['name'] }}" width="170" height="44" style="object-fit: contain;" />
                        @else
                            <span style="font-size: 10px; color: #475569;">Area tanda tangan</span>
                        @endif
                    </div>
                    <div>
                        <div class="sig-pdf-name">( {{ $state['name'] }} )</div>
                        @if($state['title'] !== '')
                            <div class="sig-pdf-meta">{{ $state['title'] }}</div>
                        @endif
                        <div class="sig-pdf-meta">Disetujui digital · {{ now()->format('d/m/Y H:i') }}</div>
                    </div>
                </div>
            </div>

            <div>
                <div style="font-size: 12px; font-weight: 600; color: var(--sig-text-sec); margin-bottom: 8px;">
                    Hak Approval Dokumen Akun Anda
                </div>
                @if(! empty($state['granted_docs']))
                    <div class="sig-doc-tags">
                        @foreach($state['granted_docs'] as $docLabel)
                            <span class="sig-pill sig-pill-blue">{{ $docLabel }}</span>
                        @endforeach
                    </div>
                @else
                    <div class="sig-note">Akun Anda saat ini tidak memiliki permission approval dokumen. Hubungi Super Admin bila diperlukan.</div>
                @endif
            </div>

            <div class="sig-note">
                File tanda tangan disimpan di penyimpanan privat server (tidak dapat diakses lewat URL publik). Setiap kali Anda menyetujui dokumen, salinan snapshot permanen ikut disimpan agar dokumen historis tidak ikut berubah.
            </div>
        </div>
    </div>
</x-filament-panels::page>
