<template>
  <div class="min-h-screen bg-gray-100 flex items-center justify-center p-4">
    <div class="bg-white rounded-lg shadow-lg p-8 w-full max-w-2xl">
      <h1 class="text-3xl font-bold text-gray-800 mb-6 text-center">Form Tanda Tangan</h1>
      
      <form @submit.prevent="submitForm" class="space-y-6">
        <div>
          <label for="nama" class="block text-sm font-medium text-gray-700 mb-2">
            Nama
          </label>
          <input
            type="text"
            id="nama"
            v-model="formData.nama"
            required
            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none"
            placeholder="Masukkan nama Anda"
          />
        </div>

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-2">
            Tanda Tangan
          </label>
          <div class="border-2 border-gray-300 rounded-lg p-4 bg-gray-50">
            <canvas
              ref="signatureCanvas"
              @mousedown="startDrawing"
              @mousemove="draw"
              @mouseup="stopDrawing"
              @mouseleave="stopDrawing"
              @touchstart="startDrawing"
              @touchmove="draw"
              @touchend="stopDrawing"
              class="border border-gray-400 bg-white cursor-crosshair w-full"
              width="600"
              height="200"
            ></canvas>
            <div class="mt-3 flex justify-between items-center">
              <button
                type="button"
                @click="clearSignature"
                class="px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition"
              >
                Clear
              </button>
              <button
                type="button"
                @click="captureFromWacom"
                class="px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition"
              >
                Capture from Wacom STU 430
              </button>
            </div>
          </div>
          <p class="text-sm text-gray-500 mt-2">
            Tanda tangan menggunakan mouse/touch atau klik tombol untuk menggunakan Wacom STU 430
          </p>
        </div>

        <div v-if="message" :class="messageClass" class="p-4 rounded-lg">
          {{ message }}
        </div>

        <button
          type="submit"
          :disabled="loading"
          class="w-full py-3 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700 transition disabled:bg-gray-400 disabled:cursor-not-allowed"
        >
          {{ loading ? 'Submitting...' : 'Submit' }}
        </button>
      </form>
    </div>
  </div>
</template>

<script>
import axios from 'axios';

export default {
  name: 'SignatureForm',
  data() {
    return {
      formData: {
        nama: '',
        tanda_tangan: ''
      },
      isDrawing: false,
      context: null,
      loading: false,
      message: '',
      messageClass: '',
      sdkReady: false,
      sdkCheckRetries: 0,
      MAX_RETRIES: 20,
      wacomTablet: null,
      wacomPenData: [],
      wacomCapability: null,
      wacomInkThreshold: null
    };
  },
  mounted() {
    const canvas = this.$refs.signatureCanvas;
    this.context = canvas.getContext('2d');
    this.context.strokeStyle = '#000';
    this.context.lineWidth = 2;
    this.context.lineCap = 'round';
    
    this.checkSigCaptXReady();
  },
  methods: {
    checkSigCaptXReady() {
      this.sdkCheckRetries++;
      
      if (typeof WacomGSS === 'undefined' || typeof WacomGSS.STU === 'undefined') {
        console.log('WacomGSS.STU namespace not found');
        if (this.sdkCheckRetries < this.MAX_RETRIES) {
          setTimeout(() => this.checkSigCaptXReady(), 1000);
        }
        return;
      }

      if (WacomGSS.STU.isServiceReady()) {
        this.sdkReady = true;
        this.sdkCheckRetries = 0;
        console.log('SigCaptX Web Service: ready');
      } else {
        console.log('SigCaptX Web Service: not connected (attempt ' + this.sdkCheckRetries + ')');
        if (this.sdkCheckRetries < this.MAX_RETRIES) {
          setTimeout(() => this.checkSigCaptXReady(), 1000);
        } else {
          console.warn('SigCaptX Web Service: unable to connect after ' + this.MAX_RETRIES + ' attempts');
        }
      }
    },
    
    captureFromWacom() {
      if (typeof WacomGSS === 'undefined' || typeof WacomGSS.STU === 'undefined') {
        this.showMessage('Wacom SigCaptX SDK not loaded. Make sure q.js and wgssStuSdk.js are included.', 'error');
        return;
      }

      if (!WacomGSS.STU.isServiceReady()) {
        this.showMessage(
          'SigCaptX service is not running. Make sure Wacom STU SigCaptX is installed and the service (wgssSTI_Service) is running.',
          'error'
        );
        return;
      }

      const self = this;
      const p = new WacomGSS.STU.Protocol();
      let intf;
      let usbDevices;

      WacomGSS.STU.isDCAReady()
        .then(function(message) {
          if (!message) {
            throw new Error('Device Control App (DCA) is not ready. Restart the SigCaptX service.');
          }
          WacomGSS.STU.onDCAtimeout = function() {
            console.log('DCA disconnected');
            self.cleanupWacom();
          };
          return WacomGSS.STU.getUsbDevices();
        })
        .then(function(message) {
          if (message == null || message.length === 0) {
            throw new Error('No Wacom STU device found. Please connect your Wacom STU 430 via USB.');
          }
          usbDevices = message;
          console.log('Found USB devices: ' + JSON.stringify(message));
          return WacomGSS.STU.isSupportedUsbDevice(usbDevices[0].idVendor, usbDevices[0].idProduct);
        })
        .then(function(message) {
          intf = new WacomGSS.STU.UsbInterface();
          return intf.Constructor();
        })
        .then(function(message) {
          return intf.connect(usbDevices[0], true);
        })
        .then(function(message) {
          self.wacomTablet = new WacomGSS.STU.Tablet();
          return self.wacomTablet.Constructor(intf);
        })
        .then(function(message) {
          intf = null;
          return self.wacomTablet.getInkThreshold();
        })
        .then(function(message) {
          self.wacomInkThreshold = message;
          return self.wacomTablet.getCapability();
        })
        .then(function(message) {
          self.wacomCapability = message;
          self.openWacomCaptureWindow(message.screenWidth, message.screenHeight);
          return self.wacomTablet.getProductId();
        })
        .then(function(message) {
          return WacomGSS.STU.ProtocolHelper.simulateEncodingFlag(message, self.wacomCapability.encodingFlag);
        })
        .then(function(message) {
          var encodingFlag = message;
          if ((encodingFlag & p.EncodingFlag.EncodingFlag_24bit) !== 0) {
            return self.wacomTablet.supportsWrite()
              .then(function(msg) {
                self.wacomEncodingMode = msg ? p.EncodingMode.EncodingMode_24bit_Bulk : p.EncodingMode.EncodingMode_24bit;
              });
          } else if ((encodingFlag & p.EncodingFlag.EncodingFlag_16bit) !== 0) {
            return self.wacomTablet.supportsWrite()
              .then(function(msg) {
                self.wacomEncodingMode = msg ? p.EncodingMode.EncodingMode_16bit_Bulk : p.EncodingMode.EncodingMode_16bit;
              });
          } else {
            self.wacomEncodingMode = p.EncodingMode.EncodingMode_1bit;
          }
        })
        .then(function(message) {
          return self.wacomTablet.setClearScreen();
        })
        .then(function(message) {
          return self.wacomTablet.isSupported(p.ReportId.ReportId_PenDataOptionMode);
        })
        .then(function(message) {
          if (message) {
            return self.wacomTablet.getProductId()
              .then(function(pid) {
                var penDataOptionMode = p.PenDataOptionMode.PenDataOptionMode_None;
                switch (pid) {
                  case WacomGSS.STU.ProductId.ProductId_520A:
                    penDataOptionMode = p.PenDataOptionMode.PenDataOptionMode_TimeCount;
                    break;
                  case WacomGSS.STU.ProductId.ProductId_430:
                  case WacomGSS.STU.ProductId.ProductId_530:
                  case WacomGSS.STU.ProductId.ProductId_540:
                    penDataOptionMode = p.PenDataOptionMode.PenDataOptionMode_TimeCountSequence;
                    break;
                }
                return self.wacomTablet.setPenDataOptionMode(penDataOptionMode);
              });
          } else {
            self.wacomEncodingMode = p.EncodingMode.EncodingMode_1bit;
          }
        })
        .then(function(message) {
          self.drawWacomButtons();
          var canvasImage = self.wacomCanvas.toDataURL("image/jpeg");
          return WacomGSS.STU.ProtocolHelper.resizeAndFlatten(
            canvasImage, 0, 0, 0, 0,
            self.wacomCapability.screenWidth,
            self.wacomCapability.screenHeight,
            self.wacomEncodingMode, 1, false, 0, true
          );
        })
        .then(function(message) {
          self.wacomImgData = message;
          return self.wacomTablet.writeImage(self.wacomEncodingMode, message);
        })
        .then(function(message) {
          return self.wacomTablet.setInkingMode(p.InkingMode.InkingMode_On);
        })
        .then(function(message) {
          var reportHandler = new WacomGSS.STU.ProtocolHelper.ReportHandler();
          self.wacomLastPoint = { x: 0, y: 0 };
          self.wacomIsDown = false;
          self.wacomPenData = [];

          var penData = function(report) {
            self.processWacomButtons(report);
            self.processWacomPoint(report);
            self.wacomPenData.push(report);
          };
          var penDataEncryptedOption = function(report) {
            self.processWacomButtons(report.penData[0]);
            self.processWacomPoint(report.penData[0]);
            self.processWacomButtons(report.penData[1]);
            self.processWacomPoint(report.penData[1]);
            self.wacomPenData.push(report.penData[0], report.penData[1]);
          };

          reportHandler.onReportPenData = penData;
          reportHandler.onReportPenDataOption = penData;
          reportHandler.onReportPenDataTimeCountSequence = penData;
          reportHandler.onReportPenDataEncrypted = penDataEncryptedOption;
          reportHandler.onReportPenDataEncryptedOption = penDataEncryptedOption;
          reportHandler.onReportPenDataTimeCountSequenceEncrypted = penData;
          reportHandler.onReportDevicePublicKey = function() {};
          reportHandler.onReportEncryptionStatus = function() {};
          reportHandler.decrypt = function() {};
          return reportHandler.startReporting(self.wacomTablet, true);
        })
        .fail(function(ex) {
          console.error('Wacom capture error:', ex);
          self.showMessage('Error: ' + (ex.message || ex), 'error');
          self.cleanupWacom();
        });
    },

    openWacomCaptureWindow(width, height) {
      this.wacomModalBg = document.createElement('div');
      this.wacomModalBg.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.6);z-index:9998;';
      document.body.appendChild(this.wacomModalBg);

      this.wacomFormDiv = document.createElement('div');
      this.wacomFormDiv.style.cssText = 'position:fixed;z-index:9999;background:#fff;border-radius:8px;box-shadow:0 4px 24px rgba(0,0,0,0.3);' +
        'top:' + (window.innerHeight / 2 - height / 2) + 'px;' +
        'left:' + (window.innerWidth / 2 - width / 2) + 'px;' +
        'width:' + width + 'px;height:' + height + 'px;';
      document.body.appendChild(this.wacomFormDiv);

      this.wacomCanvas = document.createElement('canvas');
      this.wacomCanvas.width = width;
      this.wacomCanvas.height = height;
      this.wacomFormDiv.appendChild(this.wacomCanvas);
      this.wacomCtx = this.wacomCanvas.getContext('2d');

      const self = this;
      this.wacomCanvas.addEventListener('click', function(event) {
        var posX = event.pageX - self.wacomFormDiv.offsetLeft;
        var posY = event.pageY - self.wacomFormDiv.offsetTop;
        if (self.wacomBtns) {
          for (var i = 0; i < self.wacomBtns.length; i++) {
            var b = self.wacomBtns[i].Bounds;
            if (posX >= b.x && posX <= b.x + b.width && posY >= b.y && posY <= b.y + b.height) {
              self.wacomBtns[i].Click();
              break;
            }
          }
        }
      });
    },

    drawWacomButtons() {
      var cap = this.wacomCapability;
      var w2 = cap.screenWidth / 3;
      var w3 = cap.screenWidth / 3;
      var w1 = cap.screenWidth - w2 - w3;
      var y = cap.screenHeight * 6 / 7;
      var h = cap.screenHeight - y;

      this.wacomBtns = [
        { Bounds: { x: 0, y: y, width: w1, height: h }, Text: 'OK', Click: () => this.wacomOk() },
        { Bounds: { x: w1, y: y, width: w2, height: h }, Text: 'Clear', Click: () => this.wacomClear() },
        { Bounds: { x: w1 + w2, y: y, width: w3, height: h }, Text: 'Cancel', Click: () => this.wacomCancel() }
      ];

      this.clearWacomCanvas();

      var ctx = this.wacomCtx;
      ctx.save();
      ctx.setTransform(1, 0, 0, 1, 0, 0);
      ctx.beginPath();
      ctx.lineWidth = 1;
      ctx.strokeStyle = 'black';
      ctx.font = '30px Arial';

      for (var i = 0; i < this.wacomBtns.length; i++) {
        var btn = this.wacomBtns[i];
        ctx.fillStyle = 'lightgrey';
        ctx.fillRect(btn.Bounds.x, btn.Bounds.y, btn.Bounds.width, btn.Bounds.height);
        ctx.fillStyle = 'black';
        ctx.rect(btn.Bounds.x, btn.Bounds.y, btn.Bounds.width, btn.Bounds.height);
        var xPos = btn.Bounds.x + ((btn.Bounds.width / 2) - (ctx.measureText(btn.Text).width / 2));
        ctx.fillText(btn.Text, xPos, btn.Bounds.y + 26);
      }
      ctx.stroke();
      ctx.closePath();
      ctx.restore();
    },

    clearWacomCanvas() {
      this.wacomCtx.save();
      this.wacomCtx.setTransform(1, 0, 0, 1, 0, 0);
      this.wacomCtx.fillStyle = 'white';
      this.wacomCtx.fillRect(0, 0, this.wacomCanvas.width, this.wacomCanvas.height);
      this.wacomCtx.restore();
    },

    processWacomButtons(point) {
      var cap = this.wacomCapability;
      var nx = Math.round(this.wacomCanvas.width * point.x / cap.tabletMaxX);
      var ny = Math.round(this.wacomCanvas.height * point.y / cap.tabletMaxY);
      var isDown2 = this.wacomIsDown
        ? !(point.pressure <= this.wacomInkThreshold.offPressureMark)
        : (point.pressure > this.wacomInkThreshold.onPressureMark);

      var btn = -1;
      for (var i = 0; i < this.wacomBtns.length; i++) {
        var b = this.wacomBtns[i].Bounds;
        if (nx >= b.x && nx <= b.x + b.width && ny >= b.y && ny <= b.y + b.height) {
          btn = i;
          break;
        }
      }

      if (this.wacomIsDown && !isDown2) {
        if (btn !== -1 && this.wacomClickBtn === btn) {
          this.wacomBtns[btn].Click();
        }
        this.wacomClickBtn = -1;
      } else if (btn !== -1 && !this.wacomIsDown && isDown2) {
        this.wacomClickBtn = btn;
      }
      return btn === -1;
    },

    processWacomPoint(point) {
      var cap = this.wacomCapability;
      var nx = Math.round(this.wacomCanvas.width * point.x / cap.tabletMaxX);
      var ny = Math.round(this.wacomCanvas.height * point.y / cap.tabletMaxY);
      var nextPt = { x: nx, y: ny };
      var isDown2 = this.wacomIsDown
        ? !(point.pressure <= this.wacomInkThreshold.offPressureMark)
        : (point.pressure > this.wacomInkThreshold.onPressureMark);

      if (!this.wacomIsDown && isDown2) {
        this.wacomLastPoint = nextPt;
      }

      var dist = Math.pow(this.wacomLastPoint.x - nextPt.x, 2) + Math.pow(this.wacomLastPoint.y - nextPt.y, 2);
      if ((isDown2 && 10 < dist) || (this.wacomIsDown && !isDown2)) {
        this.wacomCtx.beginPath();
        this.wacomCtx.moveTo(this.wacomLastPoint.x, this.wacomLastPoint.y);
        this.wacomCtx.lineTo(nextPt.x, nextPt.y);
        this.wacomCtx.stroke();
        this.wacomCtx.closePath();
        this.wacomLastPoint = nextPt;
      }
      this.wacomIsDown = isDown2;
    },

    wacomOk() {
      this.generateSignatureImage();
      this.showMessage('Signature captured from Wacom STU device', 'success');
      this.closeWacomCapture();
    },

    wacomClear() {
      this.wacomPenData = [];
      this.clearWacomCanvas();
      this.drawWacomButtons();
      if (this.wacomTablet && this.wacomImgData) {
        this.wacomTablet.writeImage(this.wacomEncodingMode, this.wacomImgData);
      }
    },

    wacomCancel() {
      this.closeWacomCapture();
    },

    generateSignatureImage() {
      var signCanvas = this.$refs.signatureCanvas;
      var signCtx = signCanvas.getContext('2d');
      signCtx.clearRect(0, 0, signCanvas.width, signCanvas.height);
      signCtx.fillStyle = 'white';
      signCtx.fillRect(0, 0, signCanvas.width, signCanvas.height);
      signCtx.lineWidth = 1;
      signCtx.strokeStyle = 'black';

      var lastPt = { x: 0, y: 0 };
      var isDown = false;

      for (var i = 0; i < this.wacomPenData.length; i++) {
        var point = this.wacomPenData[i];
        var nx = Math.round(signCanvas.width * point.x / this.wacomCapability.tabletMaxX);
        var ny = Math.round(signCanvas.height * point.y / this.wacomCapability.tabletMaxY);
        var nextPt = { x: nx, y: ny };
        var isDown2 = isDown
          ? !(point.pressure <= this.wacomInkThreshold.offPressureMark)
          : (point.pressure > this.wacomInkThreshold.onPressureMark);

        if (!isDown && isDown2) {
          lastPt = nextPt;
        }
        var dist = Math.pow(lastPt.x - nextPt.x, 2) + Math.pow(lastPt.y - nextPt.y, 2);
        if ((isDown2 && 10 < dist) || (isDown && !isDown2)) {
          signCtx.beginPath();
          signCtx.moveTo(lastPt.x, lastPt.y);
          signCtx.lineTo(nextPt.x, nextPt.y);
          signCtx.stroke();
          signCtx.closePath();
          lastPt = nextPt;
        }
        isDown = isDown2;
      }
      this.formData.tanda_tangan = signCanvas.toDataURL('image/png');
    },

    closeWacomCapture() {
      var self = this;
      if (this.wacomTablet) {
        var p = new WacomGSS.STU.Protocol();
        this.wacomTablet.setInkingMode(p.InkingMode.InkingMode_Off)
          .then(function() { return self.wacomTablet.endCapture(); })
          .then(function() {
            if (self.wacomImgData) return self.wacomImgData.remove();
          })
          .then(function() {
            self.wacomImgData = null;
            return self.wacomTablet.setClearScreen();
          })
          .then(function() { return self.wacomTablet.disconnect(); })
          .then(function() {
            self.wacomTablet = null;
            self.removeWacomModal();
          })
          .fail(function(err) {
            console.error('Disconnect error:', err);
            self.wacomTablet = null;
            self.removeWacomModal();
          });
      } else {
        this.removeWacomModal();
      }
    },

    removeWacomModal() {
      WacomGSS.STU.onDCAtimeout = null;
      if (this.wacomModalBg && this.wacomModalBg.parentNode) {
        document.body.removeChild(this.wacomModalBg);
      }
      if (this.wacomFormDiv && this.wacomFormDiv.parentNode) {
        document.body.removeChild(this.wacomFormDiv);
      }
    },

    cleanupWacom() {
      if (this.wacomTablet) {
        try { this.wacomTablet.disconnect(); } catch(e) {}
        this.wacomTablet = null;
      }
      this.removeWacomModal();
    },
    
    startDrawing(e) {
      this.isDrawing = true;
      const rect = this.$refs.signatureCanvas.getBoundingClientRect();
      const x = (e.clientX || e.touches[0].clientX) - rect.left;
      const y = (e.clientY || e.touches[0].clientY) - rect.top;
      this.context.beginPath();
      this.context.moveTo(x, y);
    },
    
    draw(e) {
      if (!this.isDrawing) return;
      e.preventDefault();
      const rect = this.$refs.signatureCanvas.getBoundingClientRect();
      const x = (e.clientX || e.touches[0].clientX) - rect.left;
      const y = (e.clientY || e.touches[0].clientY) - rect.top;
      this.context.lineTo(x, y);
      this.context.stroke();
    },
    
    stopDrawing() {
      if (this.isDrawing) {
        this.isDrawing = false;
        this.formData.tanda_tangan = this.$refs.signatureCanvas.toDataURL();
      }
    },
    
    clearSignature() {
      const canvas = this.$refs.signatureCanvas;
      this.context.clearRect(0, 0, canvas.width, canvas.height);
      this.formData.tanda_tangan = '';
    },
    
    async submitForm() {
      if (!this.formData.tanda_tangan) {
        this.showMessage('Please provide a signature', 'error');
        return;
      }
      
      this.loading = true;
      this.message = '';
      
      try {
        const response = await axios.post('/api/signatures', this.formData);
        
        if (response.data.success) {
          this.showMessage('Form submitted successfully!', 'success');
          this.formData.nama = '';
          this.clearSignature();
        }
      } catch (error) {
        console.error('Submission error:', error);
        this.showMessage('Error submitting form: ' + (error.response?.data?.message || error.message), 'error');
      } finally {
        this.loading = false;
      }
    },
    
    showMessage(msg, type) {
      this.message = msg;
      this.messageClass = type === 'success' 
        ? 'bg-green-100 text-green-800 border border-green-300'
        : 'bg-red-100 text-red-800 border border-red-300';
      
      setTimeout(() => {
        this.message = '';
      }, 5000);
    }
  }
};
</script>
