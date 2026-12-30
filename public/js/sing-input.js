class VoiceInput extends AudioWorkletProcessor {
    constructor({processorOptions: {start}}) {
        super();
        this.start = Math.round(start * sampleRate);
        this.buffer = new Float32Array(4096);
        this.used = 0;
    }
    process(inputs) {
        const channel = inputs[0][0];
        if (!channel) return true;
        for (let i = Math.max(0, this.start - currentFrame); i < channel.length; i++) {
            this.buffer[this.used++] = channel[i];
            if (this.used === this.buffer.length) {
                this.port.postMessage(this.buffer);
                this.used = 0;
            }
        }
        return true;
    }
}
registerProcessor('voice-input', VoiceInput);
