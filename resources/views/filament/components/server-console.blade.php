<x-filament::widget :class="$this->compact ? 'console-pane' : null">
    @assets
    @php
        $userFont = (string) user()?->getCustomization(\App\Enums\CustomizationKey::ConsoleFont);
        $userFontSize = (int) user()?->getCustomization(\App\Enums\CustomizationKey::ConsoleFontSize);
        $userRows = (int) user()?->getCustomization(\App\Enums\CustomizationKey::ConsoleRows);

        $terminalPrelude = str(config('app.name'))->slug()->lower()->toString();

        $componentName = fn (string $class) => app('livewire.finder')->normalizeName($class);
    @endphp
    @if($userFont !== "monospace")
        <link rel="preload" href="{{ asset("storage/fonts/{$userFont}.ttf") }}" as="font" crossorigin>
        <style>
            @font-face {
                font-family: '{{ $userFont }}';
                src: url('{{ asset("storage/fonts/{$userFont}.ttf") }}');
            }
        </style>
    @endif
    @vite(['resources/js/console.js', 'resources/css/console.css'])
    @endassets

    @if ($this->compact)
        <div class="console-pane-header" draggable="true">
            <x-filament::icon icon="tabler-grip-vertical" class="console-pane-grip h-4 w-4" />

            <a
                href="{{ \App\Filament\Server\Pages\Console::getUrl(panel: 'server', tenant: $this->server) }}"
                class="console-pane-title"
                title="{{ $this->server->name }}"
                draggable="false"
            >{{ $this->server->name }}</a>

            <span class="console-pane-status" data-state="" wire:ignore>
                <span class="console-pane-status-dot"></span>
                <span class="console-pane-status-label">{{ \App\Filament\Server\Widgets\ServerOverview::UNKNOWN }}</span>
            </span>
        </div>
    @endif

    <div @class(['console-terminal', 'console-terminal--standalone' => !$this->authorizeSendCommand()]) wire:ignore>
        <div class="console-terminal-screen"></div>

        <div class="console-tools">
            <x-filament::icon-button
                class="console-copy"
                icon="tabler-copy"
                color="gray"
                size="sm"
                :label="trans('server/console.copy')"
                :tooltip="trans('server/console.copy')"
            />
            <x-filament::icon-button
                class="console-download"
                icon="tabler-download"
                color="gray"
                size="sm"
                :label="trans('server/console.download')"
                :tooltip="trans('server/console.download')"
            />
        </div>

        <button
            class="console-scroll-bottom"
            type="button"
            tabindex="-1"
            aria-hidden="true"
            title="{{ trans('server/console.scroll_to_bottom') }}"
            aria-label="{{ trans('server/console.scroll_to_bottom') }}"
        >
            <x-filament::icon icon="tabler-arrow-down" class="h-4 w-4" />
        </button>
    </div>

    @if ($this->authorizeSendCommand())
        <div class="console-command" style="font-family: '{{ $userFont }}', monospace;">
            <x-filament::icon
                icon="tabler-chevrons-right"
                class="console-command-icon h-4 w-4 shrink-0"
            />
            <input
                class="console-command-input w-full bg-transparent border-none p-0 focus:outline-none focus:ring-0"
                type="text"
                :readonly="{{ $this->canSendCommand() ? 'false' : 'true' }}"
                title="{{ $this->canSendCommand() ? '' : trans('server/console.command_blocked_title') }}"
                placeholder="{{ $this->canSendCommand() ? trans('server/console.command') : trans('server/console.command_blocked') }}"
                wire:model="input"
                wire:keydown.enter="enter"
                wire:keydown.up.prevent="up"
                wire:keydown.down="down"
            >
        </div>
    @endif

    @script
    <script>
        // Look elements up from this component, not the document: the multi-console
        // page renders one of these per server.
        const root = $wire.$el;
        const compact = @js($this->compact);
        const serverUuid = @js($this->server->uuid);

        let theme = {
            // The padded .console-terminal wrapper paints the background, so the padding matches.
            background: 'rgba(0,0,0,0)',
            cursor: 'transparent',
            black: '#000000',
            red: '#E54B4B',
            green: '#9ECE58',
            yellow: '#FAED70',
            blue: '#396FE2',
            magenta: '#BB80B3',
            cyan: '#2DDAFD',
            white: '#d0d0d0',
            brightBlack: 'rgba(255, 255, 255, 0.2)',
            brightRed: '#FF5370',
            brightGreen: '#C3E88D',
            brightYellow: '#FFCB6B',
            brightBlue: '#82AAFF',
            brightMagenta: '#C792EA',
            brightCyan: '#89DDFF',
            brightWhite: '#ffffff',
            selection: '#FAF089'
        };

        // Phones fit few columns at the profile's font size, so shrink it on narrow screens.
        const narrowScreen = window.matchMedia('(max-width: 639px)');
        const fontSizeFor = (narrow) => narrow ? Math.max(8, Math.min({{ $userFontSize }}, Math.round({{ $userFontSize }} * 0.7))) : {{ $userFontSize }};

        let options = {
            fontSize: fontSizeFor(narrowScreen.matches),
            fontFamily: '{{ $userFont }}, monospace',
            lineHeight: 1.2,
            disableStdin: true,
            cursorStyle: 'underline',
            cursorInactiveStyle: 'underline',
            allowTransparency: true,
            rows: {{ $userRows }},
            theme: theme
        };

        const { Terminal, FitAddon, WebLinksAddon, SearchAddon, SearchBarAddon, WebglAddon } = window.Xterm;

        const terminal = new Terminal(options);
        const fitAddon = new FitAddon();
        const webLinksAddon = new WebLinksAddon();
        const searchAddon = new SearchAddon();
        const searchAddonBar = new SearchBarAddon({ searchAddon });
        const webglAddon = new WebglAddon();
        terminal.loadAddon(fitAddon);
        terminal.loadAddon(webLinksAddon);
        terminal.loadAddon(searchAddon);
        terminal.loadAddon(searchAddonBar);

        // Browsers cap live WebGL contexts (about 16 in Chrome) and drop the oldest
        // past that, so fall back to the DOM renderer rather than going blank.
        webglAddon.onContextLoss(() => webglAddon.dispose());
        terminal.loadAddon(webglAddon);

        const screen = root.querySelector('.console-terminal-screen');

        terminal.open(screen);

        fitAddon.fit(); // Fixes SPA issues.

        // A pane's size comes from the grid, not the window, so refit whenever it changes.
        if (compact) {
            new ResizeObserver(() => fitAddon.fit()).observe(screen);
        }

        // Rotating the phone can cross the breakpoint.
        const updateFontSize = (event) => {
            terminal.options.fontSize = fontSizeFor(event.matches);
            fitAddon.fit();
        };

        narrowScreen.addEventListener('change', updateFontSize);

        const scrollBottomButton = root.querySelector('.console-scroll-bottom');

        const updateScrollBottomButton = () => {
            const buffer = terminal.buffer.active;
            const scrolledUp = buffer.viewportY < buffer.baseY;

            scrollBottomButton.classList.toggle('is-visible', scrolledUp);
            scrollBottomButton.tabIndex = scrolledUp ? 0 : -1;
            scrollBottomButton.setAttribute('aria-hidden', scrolledUp ? 'false' : 'true');
        };

        // onRender also covers wheel/scrollbar scrolling and output arriving while scrolled up.
        terminal.onScroll(updateScrollBottomButton);
        terminal.onRender(updateScrollBottomButton);

        scrollBottomButton.addEventListener('click', () => terminal.scrollToBottom());

        // xterm scrolls its buffer itself and lets the wheel event through once it hits
        // the top or bottom, which then scrolls the page; keep the wheel inside the console.
        root.querySelector('.console-terminal').addEventListener('wheel', (event) => event.preventDefault(), { passive: false });

        // xterm 6's scrollbar only handles the wheel, so touch drags did nothing; scroll
        // the buffer by hand. A drag the console can't follow (already at that end, or
        // sideways) is left to the page so the console never traps it.
        const consoleElement = root.querySelector('.console-terminal');
        let touch = null;
        let momentumFrame = null;

        const rowHeight = () => (screen.querySelector('.xterm-screen')?.clientHeight || 0) / terminal.rows || 16;

        const canScroll = (lines) => {
            const buffer = terminal.buffer.active;

            return lines < 0 ? buffer.viewportY > 0 : buffer.viewportY < buffer.baseY;
        };

        // Scrolls by whole rows and keeps the leftover pixels for the next move.
        const scrollByPixels = (pixels) => {
            touch.remainder += pixels;
            const lines = Math.trunc(touch.remainder / rowHeight());

            if (lines !== 0) {
                terminal.scrollLines(lines);
                touch.remainder -= lines * rowHeight();
            }
        };

        consoleElement.addEventListener('touchstart', (event) => {
            cancelAnimationFrame(momentumFrame);

            if (event.touches.length !== 1) {
                touch = null;

                return;
            }

            const { clientX, clientY } = event.touches[0];
            touch = { startX: clientX, startY: clientY, lastY: clientY, lastTime: event.timeStamp, velocity: 0, remainder: 0, captured: null };
        }, { passive: true });

        consoleElement.addEventListener('touchmove', (event) => {
            if (!touch || event.touches.length !== 1) {
                return;
            }

            const { clientX, clientY } = event.touches[0];

            if (touch.captured === null) {
                const dx = clientX - touch.startX;
                const dy = clientY - touch.startY;

                if (Math.abs(dx) < 4 && Math.abs(dy) < 4) {
                    return;
                }

                // Dragging the finger up moves the view down the log.
                touch.captured = Math.abs(dy) > Math.abs(dx) && canScroll(-dy);
            }

            if (!touch.captured) {
                return;
            }

            event.preventDefault();

            const delta = touch.lastY - clientY;
            const elapsed = Math.max(event.timeStamp - touch.lastTime, 1);
            touch.velocity = delta / elapsed;
            touch.lastY = clientY;
            touch.lastTime = event.timeStamp;

            scrollByPixels(delta);
        }, { passive: false });

        consoleElement.addEventListener('touchend', (event) => {
            if (!touch?.captured || event.touches.length !== 0) {
                return;
            }

            // Carry a flick on, slowing down, like native scrolling does.
            let velocity = event.timeStamp - touch.lastTime > 100 ? 0 : touch.velocity;
            let last = performance.now();

            const step = (now) => {
                const elapsed = now - last;
                last = now;
                velocity *= Math.pow(0.95, elapsed / 16);

                if (!touch || Math.abs(velocity) < 0.02 || !canScroll(velocity)) {
                    return;
                }

                scrollByPixels(velocity * elapsed);
                momentumFrame = requestAnimationFrame(step);
            };

            momentumFrame = requestAnimationFrame(step);
        });

        window.addEventListener('load', () => {
            fitAddon.fit();
        });

        window.addEventListener('resize', () => {
            fitAddon.fit();
        });

        terminal.attachCustomKeyEventHandler((event) => {
            if ((event.ctrlKey || event.metaKey) && event.key === 'c') {
                navigator.clipboard.writeText(terminal.getSelection());
                return false;
            } else if ((event.ctrlKey || event.metaKey) && event.key === 'f') {
                event.preventDefault();
                searchAddonBar.show();
                return false;
            } else if (event.key === 'Escape') {
                searchAddonBar.hidden();
            }
            return true;
        });

        // The whole scrollback as plain text: xterm keeps the text without its colour codes,
        // and a line the terminal wrapped to fit its width is joined back to the one before it.
        const consoleText = () => {
            const buffer = terminal.buffer.active;
            const lines = [];
            for (let i = 0; i < buffer.length; i++) {
                const line = buffer.getLine(i);
                if (!line) {
                    continue;
                }
                const text = line.translateToString(true);
                if (line.isWrapped && lines.length) {
                    lines[lines.length - 1] += text;
                } else {
                    lines.push(text);
                }
            }
            while (lines.length && lines[lines.length - 1] === '') {
                lines.pop();
            }
            return lines.join('\n') + '\n';
        };

        root.querySelector('.console-copy').addEventListener('click', () => {
            navigator.clipboard.writeText(consoleText())
                .then(() => new window.FilamentNotification().title(@js(trans('server/console.copied'))).success().send())
                .catch(() => new window.FilamentNotification().title(@js(trans('server/console.copy_failed'))).danger().send());
        });

        root.querySelector('.console-download').addEventListener('click', () => {
            const now = new Date();
            const pad = (n) => String(n).padStart(2, '0');
            const stamp = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}-${pad(now.getSeconds())}`;
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([consoleText()], { type: 'text/plain' }));
            link.download = `${@js(str($this->server->name)->slug()->toString() ?: 'server')}-console-${stamp}.log`;
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        });

        const TERMINAL_PRELUDE = '\u001b[1m\u001b[33m{{ $terminalPrelude }}@' + @js($this->server->name) + ' ~ \u001b[0m';

        const handleConsoleOutput = (line, prelude = false) =>
            terminal.writeln((prelude ? TERMINAL_PRELUDE : '') + line.replace(/(?:\r\n|\r|\n)$/im, '') + '\u001b[0m');

        const handleTransferStatus = (status) =>
            status === 'failure' && terminal.writeln(TERMINAL_PRELUDE + 'Transfer has failed.\u001b[0m');

        const handleDaemonErrorOutput = (line) =>
            terminal.writeln(TERMINAL_PRELUDE + '\u001b[1m\u001b[41m' + line.replace(/(?:\r\n|\r|\n)$/im, '') + '\u001b[0m');

        const handlePowerChangeEvent = (state) =>
            terminal.writeln(TERMINAL_PRELUDE + 'Server marked as ' + state + '...\u001b[0m');

        let socket;
        let reconnectAttempts = 0;
        let reconnectTimer = null;
        let tornDown = false;
        let authenticated = false;
        const pendingActions = [];

        const statusLabels = @js(collect(\App\Enums\ContainerStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->getLabel()]));

        // Compact panes show the state in their own header; window.ServerStats and the
        // stats widgets belong to the single-server console page.
        const setPaneStatus = (state) => {
            const status = root.querySelector('.console-pane-status');

            if (!status || typeof state !== 'string') {
                return;
            }

            status.dataset.state = state;
            status.querySelector('.console-pane-status-label').textContent = statusLabels[state] ?? state;
        };

        if (!compact) {
            window.ServerStats.configure({
                uuid: serverUuid,
                binaryPrefix: @js((bool) config('panel.use_binary_prefix')),
                period: @js((int) user()?->getCustomization(\App\Enums\CustomizationKey::ConsoleGraphPeriod)),
                locale: @js(str_replace('_', '-', user()->language ?? 'en')),
                timezone: @js(user()->timezone ?? 'UTC'),
                offlineLabel: @js(\App\Enums\ContainerStatus::Offline->getLabel()),
                unknownLabel: @js(\App\Filament\Server\Widgets\ServerOverview::UNKNOWN),
                statusLabels: statusLabels,
            });
        }

        let statusIsLive = @js($this->server->status === null);

        const setStatText = (id, value) => {
            const element = document.getElementById(id);

            if (element) {
                element.textContent = value;
            }
        };

        const pushToWidgets = () => {
            if (compact) {
                return;
            }

            Livewire.dispatchTo(@js($componentName(\App\Filament\Server\Widgets\ServerCpuChart::class)), 'updateChartData', { data: window.ServerStats.cpuData() });
            Livewire.dispatchTo(@js($componentName(\App\Filament\Server\Widgets\ServerMemoryChart::class)), 'updateChartData', { data: window.ServerStats.memoryData() });
            Livewire.dispatchTo(@js($componentName(\App\Filament\Server\Widgets\ServerNetworkChart::class)), 'updateChartData', { data: window.ServerStats.networkData() });
            Livewire.dispatchTo(@js($componentName(\App\Filament\Server\Widgets\ServerDiskIoChart::class)), 'updateChartData', { data: window.ServerStats.diskIoData() });

            const latest = window.ServerStats.latest();
            const state = window.ServerStats.state();

            if (latest) {
                setStatText('server-network-heading', `- ↓${window.ServerStats.bytesToReadable(latest.rx)} - ↑${window.ServerStats.bytesToReadable(latest.tx)}`);
                setStatText('server-disk-io-heading', latest.read == null
                    ? `- ${window.ServerStats.unknownLabel()}`
                    : `- R ${window.ServerStats.bytesToReadable(latest.read)} - W ${window.ServerStats.bytesToReadable(latest.write)}`);
                setStatText('server-stat-disk', latest.disk === 0 ? window.ServerStats.unknownLabel() : window.ServerStats.bytesToReadable(latest.disk));
            }

            // An offline server shows just the label, like the old PHP did, without the limit.
            const setUsage = (id, format) => {
                const element = document.getElementById(id);

                if (!element) {
                    return;
                }

                if (state === 'offline') {
                    element.textContent = window.ServerStats.offlineLabel();

                    return;
                }

                const value = state === null || !latest ? window.ServerStats.unknownLabel() : format(latest);

                element.textContent = value + (element.dataset.limit ?? '');
            };

            setUsage('server-stat-cpu', (sample) => `${window.ServerStats.formatNumber(sample.cpu, 2, 0)} %`);
            setUsage('server-stat-memory', (sample) => window.ServerStats.bytesToReadable(sample.memory));

            if (statusIsLive) {
                setStatText('server-stat-status', window.ServerStats.statusText());
            }
        };

        // The widgets load lazily, usually after the socket's first frames, and render
        // placeholders until the next frame; replay the latest values as each one loads.
        const widgetNames = @js(collect([
            \App\Filament\Server\Widgets\ServerOverview::class,
            \App\Filament\Server\Widgets\ServerCpuChart::class,
            \App\Filament\Server\Widgets\ServerMemoryChart::class,
            \App\Filament\Server\Widgets\ServerNetworkChart::class,
            \App\Filament\Server\Widgets\ServerDiskIoChart::class,
        ])->map($componentName)->values());

        const stopReplayingOnWidgetLoad = compact ? () => {} : Livewire.hook('commit', ({ component, succeed }) => {
            if (widgetNames.includes(component.name)) {
                succeed(() => setTimeout(pushToWidgets));
            }
        });

        // send() throws while a reconnect attempt is still CONNECTING; a message
        // to a dead socket is dropped, exactly as it was before the retries.
        const sendToSocket = (payload) => {
            if (socket && socket.readyState === WebSocket.OPEN) {
                socket.send(JSON.stringify(payload));
            }
        };

        // Commands and power actions issued while reconnecting would be dropped
        // silently, so hold them until the new socket authenticates.
        const sendAction = (payload) => {
            if (authenticated && socket.readyState === WebSocket.OPEN) {
                sendToSocket(payload);
            } else {
                pendingActions.push(payload);
            }
        };

        const connect = () => {
            socket = new WebSocket("{{ $this->getSocket() }}");

            // A dropped socket would otherwise leave the page frozen at its last
            // values, so reconnect quietly and only raise the banner once that fails.
            socket.onclose = (event) => {
                authenticated = false;

                if (tornDown) {
                    return;
                }

                if (reconnectAttempts >= 5) {
                    $wire.dispatchSelf('websocket-error');

                    return;
                }

                reconnectAttempts++;
                reconnectTimer = setTimeout(connect, 2000);
            };

            socket.onmessage = function(websocketMessageEvent) {
                let { event, args } = JSON.parse(websocketMessageEvent.data);

                switch (event) {
                    case 'console output':
                    case 'install output':
                        handleConsoleOutput(args[0]);
                        break;
                    case 'install completed':
                        statusIsLive = true;

                        if (!compact) {
                            $wire.dispatch('refresh-sidebar');
                            $wire.dispatch('refresh-topbar');
                            $wire.dispatch('removeAlertBanner', { id: 'server_conflict' });
                        }

                        $wire.dispatch('console-status', { uuid: serverUuid });
                        break;
                    case 'feature match':
                        if (!compact) {
                            Livewire.dispatch('mount-feature', { data: args[0] });
                        }
                        break;
                    case 'status':
                        handlePowerChangeEvent(args[0]);
                        setPaneStatus(args[0]);

                        if (!compact) {
                            window.ServerStats.setState(args[0]);
                            pushToWidgets();
                        }

                        $wire.dispatch('console-status', { state: args[0], uuid: serverUuid });
                        break;
                    case 'transfer status':
                        handleTransferStatus(args[0]);
                        break;
                    case 'daemon error':
                        handleDaemonErrorOutput(args[0]);
                        break;
                    case 'stats':
                        if (compact) {
                            try {
                                const stats = typeof args[0] === 'string' ? JSON.parse(args[0]) : args[0];

                                setPaneStatus(stats?.state);
                            } catch {}
                        } else if (window.ServerStats.push(args[0])) {
                            pushToWidgets();
                        }
                        break;
                    case 'auth success':
                        reconnectAttempts = 0;
                        authenticated = true;
                        sendToSocket({
                            'event': 'send logs',
                            'args': [null]
                        });
                        pendingActions.splice(0).forEach(sendToSocket);
                        break;
                    case 'token expiring':
                    case 'token expired':
                        $wire.dispatchSelf('token-request');
                        break;
                }
            };

            socket.onopen = (event) => {
                $wire.dispatchSelf('token-request');
            };
        };

        connect();

        const stopListeningForServerState = Livewire.on('setServerState', ({ state, uuid }) => {
            if (uuid !== serverUuid) {
                return;
            }

            sendAction({
                'event': 'set state',
                'args': [state]
            });
        });

        // wire:navigate swaps the page without unloading it, so close this server's
        // socket (and any pending reconnect) or it keeps feeding the next page's widgets.
        document.addEventListener('livewire:navigating', () => {
            tornDown = true;
            clearTimeout(reconnectTimer);
            stopListeningForServerState();
            stopReplayingOnWidgetLoad();
            narrowScreen.removeEventListener('change', updateFontSize);
            socket?.close();
        }, { once: true });

        $wire.on('sendAuthRequest', ({ token }) => {
            sendToSocket({
                'event': 'auth',
                'args': [token]
            });
        });

        $wire.on('sendServerCommand', ({ command }) => {
            terminal.scrollToBottom();

            sendAction({
                'event': 'send command',
                'args': [command]
            });
        });
    </script>
    @endscript
</x-filament::widget>
