const test = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const vm = require('node:vm');

const blade = readFileSync(join(__dirname, '../../resources/views/livewire/venue-chat-widget.blade.php'), 'utf8');
const expression = blade.match(/x-data="([\s\S]*?)"\n     @toggle-chat/)[1].replace('@js($isOpen)', 'true');

function fixture({ mime = 'audio/webm;codecs=opus', delayed = false } = {}) {
    let grant;
    const calls = [], alerts = [], recorders = [];
    const track = { stop() { this.stopped = true; } };
    const stream = { getTracks: () => [track] };
    class Recorder {
        static isTypeSupported(type) { return type === mime; }
        constructor(stream, options) {
            this.stream = stream;
            this.mimeType = options?.mimeType || mime;
            this.state = 'inactive';
            recorders.push(this);
        }
        start() { this.state = 'recording'; }
        stop() { this.state = 'inactive'; /* browser stop callbacks are async */ }
        finalDataAndStop() {
            this.state = 'inactive';
            this.ondataavailable?.({ data: new Blob(['synthetic silence'], { type: this.mimeType }) });
            this.onstop?.();
        }
    }

    const component = vm.runInNewContext('(' + expression + ')', {
        navigator: { mediaDevices: { getUserMedia: () => delayed ? new Promise(r => { grant = r; }) : Promise.resolve(stream) } },
        MediaRecorder: Recorder, Blob, File,
        setTimeout() {}, setInterval() { return 1; }, clearInterval() {},
        alert: msg => alerts.push(msg), scrollVenueChat() {},
    });
    component.$wire = {
        upload(name, file, success) { calls.push({ name, file }); success(); },
        async uploadVoice() { calls.push('commit'); },
    };
    return { component, recorders, track, calls, alerts, grant: () => grant(stream) };
}

test('Cancel discards even final nonempty data, no server-side upload', async () => {
    const f = fixture();
    await f.component.startRecording();
    f.component.cancelRecording();
    f.recorders[0].finalDataAndStop();
    assert.deepEqual(f.calls, []);
    assert.equal(f.track.stopped, true);
    assert.equal(f.component.isRecording, false);
});

test('Unsolicited end discards final data without Send', async () => {
    const f = fixture();
    await f.component.startRecording();
    f.recorders[0].finalDataAndStop();
    assert.deepEqual(f.calls, []);
    assert.equal(f.track.stopped, true);
    assert.equal(f.component.isRecording, false);
});

test('Delayed microphone grant after Cancel is discarded', async () => {
    const f = fixture({ delayed: true });
    const pending = f.component.startRecording();
    f.component.cancelRecording();
    f.grant();
    await pending;
    assert.equal(f.recorders.length, 0);
    assert.equal(f.track.stopped, true);
    assert.deepEqual(f.calls, []);
});

test('Late data from an old canceled recorder cannot release the new recorder', async () => {
    const f = fixture();
    await f.component.startRecording();
    f.component.cancelRecording();
    await f.component.startRecording();
    f.recorders[0].finalDataAndStop();
    assert.deepEqual(f.calls, []);
    assert.equal(f.component.isRecording, true);
    f.component.cancelRecording();
    f.recorders[1].finalDataAndStop();
    assert.deepEqual(f.calls, []);
});

for (const [mime, extension] of [['audio/mp4', 'm4a'], ['audio/ogg;codecs=opus', 'ogg'], ['audio/webm;codecs=opus', 'webm']]) {
    test('Explicit Send releases one ' + extension + ' recording with actual type', async () => {
        const f = fixture({ mime });
        await f.component.startRecording();
        f.component.stopRecording();
        f.component.stopRecording();
        f.recorders[0].finalDataAndStop();
        await new Promise(resolve => setImmediate(resolve));
        assert.equal(f.calls.length, 2);
        assert.equal(f.calls[0].name, 'voiceRecording');
        assert.equal(f.calls[0].file.type, mime.split(';')[0]);
        assert.ok(f.calls[0].file.name.endsWith('.' + extension));
        assert.equal(f.calls[1], 'commit');
        assert.equal(f.track.stopped, true);
        assert.equal(f.component.isUploading, false);
    });
}

test('Destroy and recorder error both discard rather than sending', async () => {
    const a = fixture();
    await a.component.startRecording();
    a.component.destroy();
    a.recorders[0].finalDataAndStop();
    assert.deepEqual(a.calls, []);
    assert.equal(a.track.stopped, true);

    const b = fixture();
    await b.component.startRecording();
    b.recorders[0].onerror();
    b.recorders[0].finalDataAndStop();
    assert.deepEqual(b.calls, []);
    assert.equal(b.track.stopped, true);
    assert.equal(b.alerts.length, 1);
});

test('Unsupported format does not request the microphone', async () => {
    const f = fixture({ mime: 'audio/unsupported' });
    await f.component.startRecording();
    assert.equal(f.recorders.length, 0);
    assert.equal(f.track.stopped, undefined);
    assert.deepEqual(f.calls, []);
    assert.equal(f.alerts.length, 1);
});
