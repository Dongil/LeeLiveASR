<!-- index.php -->
<!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8" />
  <title>실시간 음성인식 및 다중 번역 (ID 지원)</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
  <link rel="stylesheet" type="text/css" href="https://asr.xenoglobal.co.kr/css/fontstyle.css">  
  <style>
   ::-webkit-scrollbar {display: none;} 
    :root {
      --bg-color: #1a1a1a; --card-bg-color: #2c2c2c; --text-color: #e0e0e0;
      --text-color-strong: #f5f5f5; --border-color: #444; --control-bg-color: #3e3e3e;
      --control-hover-bg-color: #4a4a4a; --log-wrapper-bg-color: #222;
      --primary-color: #4a90e2; --primary-hover-color: #5aa1f2; --disabled-bg-color: #555;
      --disabled-text-color: #999; --meter-bg-color: #444; --meter-bar-color: #4caf50;
    }
    @media (prefers-color-scheme: light) {
      :root {
        --bg-color: #f5f5f7; --card-bg-color: #ffffff; --text-color: #333333;
        --text-color-strong: #111111; --border-color: #e0e0e0; --control-bg-color: #f1f3f5;
        --control-hover-bg-color: #e9ecef; --log-wrapper-bg-color: #f8f9fa;
        --disabled-bg-color: #e9ecef; --disabled-text-color: #aaaaaa; --meter-bg-color: #e0e0e0;
      }
    }
    html, body {
      background-color: var(--bg-color); color: var(--text-color);
      font-family: 'Pretendard', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
      margin: 0; padding: 0; height: 100vh; box-sizing: border-box;
      min-height: 450px; overflow: hidden;
    }
    h3 {
      font-weight: 600; color: var(--text-color-strong); margin: 0; padding: 0; 
      border: none;
    }
    .card {
      background-color: var(--card-bg-color); border: 1px solid var(--border-color);
      border-radius: 12px; padding: 1rem; box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }
    .row { display: flex; flex-direction: column; gap: .5rem; }
    .btn-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
    label { font-size: 0.95rem; color: var(--text-color); }
    select, button, textarea {
      width: 100%; padding: 0.8rem; background-color: var(--control-bg-color); color: var(--text-color);
      border: 1px solid var(--border-color); border-radius: 8px; font-size: 1rem; cursor: pointer;
      transition: background-color 0.2s ease, border-color 0.2s ease;
      box-sizing: border-box;
    }
    textarea { font-family: 'SFMono-Regular', Menlo, Consolas, 'Liberation Mono', monospace; font-size: 0.9em; resize: vertical; min-height: 200px; }
    textarea#systemLogTextarea { min-height: 100px; background-color: var(--log-wrapper-bg-color); cursor: default; }
    button { background-color: var(--primary-color); border: none; font-weight: 600; }
    button:hover:not(:disabled) { background-color: var(--primary-hover-color); }
    button:disabled { background-color: var(--disabled-bg-color); cursor: not-allowed; color: var(--disabled-text-color); }
    .meter { height: 12px; background: var(--meter-bg-color); border-radius: 6px; overflow: hidden; margin-top: 0.5rem; }
    .bar { height: 100%; width: 0%; background: var(--meter-bar-color); transition: width .08s linear; }
    .mono { font-family: 'SFMono-Regular', Menlo, Consolas, 'Liberation Mono', monospace; font-size: 2.2em; }

    .main-container {
      display: grid; grid-template-columns: 380px 1fr; gap: 1rem;
      height: calc(100vh - 2rem); position: relative; padding:1rem;
      transition: grid-template-columns 0.4s ease-in-out;
    }
    .controls-card { 
      position: relative; display: flex; flex-direction: column; 
      gap: 1.2rem; overflow-y: auto; overflow-x: hidden;
      transition: visibility 0.4s;
    }
    .main-container.sidebar-collapsed { grid-template-columns: 0 1fr; }
    .main-container.sidebar-collapsed .controls-card { visibility: hidden; }
    #sidebarToggleBtn {
      position: absolute; top: 50%; left: 410px; transform: translate(-50%, -50%); z-index: 101;
      width: 28px; height: 50px; padding: 0; border-radius: 0 8px 8px 0;
      background-color: var(--control-hover-bg-color); border: 1px solid var(--border-color); border-left: none;
      font-size: 1.2rem; display: flex; align-items: center; justify-content: center;
      cursor: pointer; transition: left 0.4s ease-in-out, background-color 0.2s ease; color: var(--text-color);
    }
    #sidebarToggleBtn:hover { background-color: var(--primary-color); }
    .main-container.sidebar-collapsed #sidebarToggleBtn { left:10px; }
    
    .output-card { display: flex; flex-direction: column; overflow: hidden; min-height: 0; min-width:300px; }
    .output-header { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 1rem; flex-wrap: wrap-reverse; }
    .view-options { display: flex; gap: 1rem; flex-wrap: wrap; flex-grow: 1; }
    .view-options label {
        display: flex; align-items: center; gap: 0.4rem; cursor: pointer;
        padding: 0.5rem 0.8rem; background-color: var(--control-bg-color); border-radius: 20px;
    }
    .output-grid { flex-grow: 1; display: grid; gap: 1rem; min-height: 0; }
    .log-container-wrapper { display: flex; flex-direction: column; background-color: var(--log-wrapper-bg-color); border-radius: 8px; padding: 0.8rem; overflow: hidden; min-height: 0; }
    .log-container-wrapper.hidden { display: none; }
    .log-container { flex-grow: 1; font-family: 'Noto Sans KR'; font-weight:500; overflow-y: auto; line-height: 1.6; word-break: keep-all; min-height: 0; }
	
    .log-container {word-break: auto-phrase}
    
    .log-container p { position: relative; margin: 0 0 0.7em 0; padding-left: 1.2em; }
    .log-container p::before {
      content: ''; position: absolute; left: 0; top: 0.3em;
      height: calc(100% - 0.4em); width: 3px; background-color: var(--primary-color); border-radius: 3px;
    }
    
    .log-header { display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; border-bottom: 1px solid var(--border-color); padding-bottom: 0.8rem; margin-bottom: 0.8rem; }
    .download-btn {
      background: transparent; border: none; color: var(--text-color); width: 32px; height: 32px;
      padding: 0; border-radius: 50%; font-size: 1.5rem; line-height: 1;
      cursor: pointer; transition: background-color 0.2s ease, color 0.2s ease, visibility 0.2s;
      display: flex; align-items: center; justify-content: center; flex-shrink: 0;
      visibility: hidden;
    }
    .log-header.has-content .download-btn { visibility: visible; }
    .download-btn:hover { background-color: var(--control-hover-bg-color); color: var(--text-color-strong); }

    .section-header { 
      display: flex; 
      align-items: center;
      gap: 0.5rem;
    }
    .config-toggle-btn { width: 32px; height: 32px; padding: 0; flex-shrink: 0; font-size: 1.5rem; border-radius: 50%; }
    .json-config-area { display: none; flex-direction: column; gap: 0.8rem; margin-top: 1rem; }
    .json-config-area.visible { display: flex; }
    .json-config-area .btn-row { grid-template-columns: repeat(3, 1fr); }
    .json-config-area p { font-size: 0.8em; margin: 0; opacity: 0.7; text-align: center; }

    #mobileControlsToggleBtn, #closeOverlayBtn { display: none; } 

    .mobile-start-stop {
        display: none;
        gap: 1rem;
    }
    .mobile-start-stop button {
        padding: 0.5rem 1rem;
    }
/*
    @media (max-width: 900px), (max-height: 500px) {
     #sidebarToggleBtn { display: none; } 
      .main-container.sidebar-collapsed { grid-template-columns: 1fr; }
      .main-container { grid-template-columns: 1fr; }
      #mobileControlsToggleBtn { display: block; width: auto; padding: 0.5rem 1rem; flex-shrink: 0; }
      
      .mobile-start-stop {
          display: flex;
      }

      .controls-card {
        visibility: visible; position: fixed; top: 1rem; left: 1rem; bottom: 1rem;
        width: 380px; max-width: calc(100vw - 2rem); z-index: 101;
        transform: translateX(calc(-100% - 1rem));
        transition: transform 0.4s ease-in-out, visibility 0s;
      }
      .main-container.sidebar-collapsed .controls-card { visibility: visible; }
      .controls-card.overlay-visible { transform: translateX(0); }
      .controls-card.overlay-visible #closeOverlayBtn {
        display: flex; position: absolute; top: 0.8rem; right: 1rem;
        width: 32px; height: 32px; padding: 0; font-size: 1.8rem; line-height: 1;
        border-radius: 50%; z-index: 102; align-items: center; justify-content: center;
        background-color: var(--control-hover-bg-color);
      }
    }
	*/
	 @media (max-width: 400px), (max-height: 400px) {
		 
     #sidebarToggleBtn { display: none; } 
	 .main-container {padding:0.5rem;}
	 
		 
		 
	 }
  </style>
</head>
<body>
  <div class="main-container" id="mainContainer">
    <div class="card controls-card" id="controlsCard">
      <button id="closeOverlayBtn" aria-label="설정 닫기">&times;</button>
      <input type="hidden" id="wsUrl" value="wss://asr.xenoglobal.co.kr:8000/ws">
      <section>
        <div class="section-header">
            <h3>장치 및 연결 설정</h3>
            <button id="toggleJsonConfigBtn" class="config-toggle-btn" aria-label="JSON 설정 열기">&#9881;</button>
        </div>

        <div id="jsonConfigArea" class="json-config-area">
            <div class="btn-row">
                <button id="btnGetConfig">서버 설정 가져오기</button>
                <button id="btnApplyConfig">적용(일시)</button>
                <button id="btnSaveConfig">저장(서버에 영구)</button>
            </div>
            <label for="configTextarea">설정 (JSON)</label>
            <textarea id="configTextarea" rows="10"></textarea>
            <p>※ 적용은 현재 접속에만, 저장은 config.json에 영구 반영됩니다.</p>
            
            <label for="systemLogTextarea" style="margin-top: 1rem;">시스템 로그</label>
            <textarea id="systemLogTextarea" rows="6" readonly></textarea>
            <p>※ 서버 연결 상태, 오류 등의 정보가 표시됩니다.</p>
        </div>

        <div class="row"> <label for="deviceSelect">장치 선택</label> <select id="deviceSelect"></select> </div>
        <div class="meter"><div id="bar" class="bar"></div></div>
        <div id="stat" class="mono" style="font-size: 0.8em; margin-top: 1rem; text-align: center;">-</div>
        <div class="btn-row"> <button id="btnStart">시작</button> <button id="btnStop" disabled>중지</button> </div>
      </section>
      
      <section>
        <h3>번역 설정</h3>
        <div class="row"> <label for="translationEngine">번역 엔진</label> <select id="translationEngine"> <option value="">번역 안함</option> <option value="deepl">DeepL</option> <option value="papago" selected>Papago</option> <option value="google">Google</option> </select> </div>
        <div class="row"> <label for="targetLanguage1">번역 언어 1</label> <select id="targetLanguage1"> <option value="" selected>선택 안함</option> <option value="en">English</option> <option value="ja">Japanese</option> <option value="zh">Chinese</option> <option value="es">Spanish</option> <option value="fr">French</option> <option value="de">German</option> <option value="ru">Russian</option> <option value="vi">Vietnamese</option> </select> </div>
        <div class="row"> <label for="targetLanguage2">번역 언어 2</label> <select id="targetLanguage2"> <option value="" selected>선택 안함</option> <option value="en">English</option> <option value="ja">Japanese</option> <option value="zh">Chinese</option> <option value="es">Spanish</option> <option value="fr">French</option> <option value="de">German</option> <option value="ru">Russian</option> <option value="vi">Vietnamese</option> </select> </div>
        <div class="row"> <label for="targetLanguage3">번역 언어 3</label> <select id="targetLanguage3"> <option value="" selected>선택 안함</option> <option value="en">English</option> <option value="ja">Japanese</option> <option value="zh">Chinese</option> <option value="es">Spanish</option> <option value="fr">French</option> <option value="de">German</option> <option value="ru">Russian</option> <option value="vi">Vietnamese</option> </select> </div>
      </section>

      <!-- [수정] '처리 설정'이라는 새로운 섹션을 만들어 '문장 인식' 옵션을 여기로 이동 -->
      <section>
        <h3>처리 설정</h3>
        <div class="row">
          <label for="useKssToggle" style="display: flex; align-items: center; justify-content: space-between; cursor: pointer;">
              <span>문장 인식</span>
              <input type="checkbox" id="useKssToggle" checked>
          </label>
        </div>
      </section>
	   <h3>메세지창</h3>
	  <div class="output-header">
        <div class="view-options">
            <label><input type="checkbox" id="toggleOriginal" checked> 원본 (한국어)</label>
            <label><input type="checkbox" id="toggleTranslated1" checked> 번역 1</label>
            <label><input type="checkbox" id="toggleTranslated2" checked> 번역 2</label>
            <label><input type="checkbox" id="toggleTranslated3" checked> 번역 3</label>
        </div>
        
        <div style="display: none; gap: 1rem; align-items: center;">
            <div class="mobile-start-stop">
                <button id="btnStartMobile">시작</button>
                <button id="btnStopMobile" disabled>중지</button>
            </div>
            <button id="mobileControlsToggleBtn">장치 및 설정</button>
        </div>
      </div>

    </div>
    
    <button id="sidebarToggleBtn">&lt;</button>

    <div class="card output-card">
      
      <div class="output-grid" id="outputGrid">
        <div id="log-original-wrapper" class="log-container-wrapper">
          <div class="log-header">
            <h3 id="titleOriginal">메시지 원본 (한국어)</h3>
            <button class="download-btn" data-target="log-original" aria-label="메시지 원본 다운로드">&#x2193;</button>
          </div>
          <div id="log-original" class="mono log-container"></div>
        </div>
        <div id="log-translated1-wrapper" class="log-container-wrapper">
          <div class="log-header">
            <h3 id="titleTranslated1">번역 결과 1</h3>
            <button class="download-btn" data-target="log-translated1" aria-label="번역 결과 1 다운로드">&#x2193;</button>
          </div>
          <div id="log-translated1" class="mono log-container"></div>
        </div>
        <div id="log-translated2-wrapper" class="log-container-wrapper">
          <div class="log-header">
            <h3 id="titleTranslated2">번역 결과 2</h3>
            <button class="download-btn" data-target="log-translated2" aria-label="번역 결과 2 다운로드">&#x2193;</button>
          </div>
          <div id="log-translated2" class="mono log-container"></div>
        </div>
        <div id="log-translated3-wrapper" class="log-container-wrapper">
          <div class="log-header">
            <h3 id="titleTranslated3">번역 결과 3</h3>
            <button class="download-btn" data-target="log-translated3" aria-label="번역 결과 3 다운로드">&#x2193;</button>
          </div>
          <div id="log-translated3" class="mono log-container"></div>
        </div>
      </div>
    </div>
  </div>

<script>
    // --- Element Selectors ---
    const mainContainer = document.getElementById('mainContainer');
    const controlsCard = document.getElementById('controlsCard');
    const sidebarToggleBtn = document.getElementById('sidebarToggleBtn');
    const mobileControlsToggleBtn = document.getElementById('mobileControlsToggleBtn');
    const closeOverlayBtn = document.getElementById('closeOverlayBtn');
    const outputGrid = document.getElementById('outputGrid');
    const wsUrlEl = document.getElementById('wsUrl');
    const btnStart = document.getElementById('btnStart');
    const btnStop = document.getElementById('btnStop');
    const btnStartMobile = document.getElementById('btnStartMobile');
    const btnStopMobile = document.getElementById('btnStopMobile');
    const deviceSelect = document.getElementById('deviceSelect');
    const translationEngineEl = document.getElementById('translationEngine');
    const toggleJsonConfigBtn = document.getElementById('toggleJsonConfigBtn');
    const jsonConfigArea = document.getElementById('jsonConfigArea');
    const configTextarea = document.getElementById('configTextarea');
    const btnGetConfig = document.getElementById('btnGetConfig');
    const btnApplyConfig = document.getElementById('btnApplyConfig');
    const btnSaveConfig = document.getElementById('btnSaveConfig');
    const systemLogTextarea = document.getElementById('systemLogTextarea');
    const useKssToggle = document.getElementById('useKssToggle');
    
    const logElements = [ document.getElementById('log-original'), document.getElementById('log-translated1'), document.getElementById('log-translated2'), document.getElementById('log-translated3') ];
    const logWrappers = [ document.getElementById('log-original-wrapper'), document.getElementById('log-translated1-wrapper'), document.getElementById('log-translated2-wrapper'), document.getElementById('log-translated3-wrapper') ];
    const toggleCheckboxes = [ document.getElementById('toggleOriginal'), document.getElementById('toggleTranslated1'), document.getElementById('toggleTranslated2'), document.getElementById('toggleTranslated3') ];
    const translationElements = [
        { select: document.getElementById('targetLanguage1'), title: document.getElementById('titleTranslated1'), baseTitle: '번역 결과 1' },
        { select: document.getElementById('targetLanguage2'), title: document.getElementById('titleTranslated2'), baseTitle: '번역 결과 2' },
        { select: document.getElementById('targetLanguage3'), title: document.getElementById('titleTranslated3'), baseTitle: '번역 결과 3' }
    ];

    // --- Global State ---
    let ws, ac, src, stream, worklet, rafId;
    let bytesSent = 0, seq = 0;

    // --- UI/UX Helper Functions ---
    const W_BREAKPOINT = 900;
    const H_BREAKPOINT = 500;
    
    function updateWindowsAndLayout() {
        logWrappers[0].classList.toggle('hidden', !toggleCheckboxes[0].checked);
        translationElements.forEach((item, index) => {
            const langIsSelected = item.select.value !== '';
            const checkboxIsChecked = toggleCheckboxes[index + 1].checked;
            logWrappers[index + 1].classList.toggle('hidden', !(langIsSelected && checkboxIsChecked));
        });
        updateOutputGridLayout();
    }
    
    function updateOutputGridLayout() {
        const visibleCount = logWrappers.filter(wrapper => !wrapper.classList.contains('hidden')).length;
        if (visibleCount === 0) return;
        const width = window.innerWidth;
        const height = window.innerHeight;
        outputGrid.style.gridTemplateRows = '';
        outputGrid.style.gridTemplateColumns = '';
        if (width <= W_BREAKPOINT) {
            outputGrid.style.gridTemplateColumns = '1fr';
            outputGrid.style.gridTemplateRows = `repeat(${visibleCount}, 1fr)`;
        } else if (height <= H_BREAKPOINT) {
            outputGrid.style.gridTemplateRows = '1fr';
            outputGrid.style.gridTemplateColumns = `repeat(${visibleCount}, 1fr)`;
        } else {
            if (visibleCount === 1) {
                outputGrid.style.gridTemplateColumns = '1fr';
            } else {
                outputGrid.style.gridTemplateColumns = 'repeat(2, 1fr)';
            }
            const numRows = Math.ceil(visibleCount / 2);
            outputGrid.style.gridTemplateRows = `repeat(${numRows}, 1fr)`;
        }
    }

    function toggleSidebar() { mainContainer.classList.toggle('sidebar-collapsed'); sidebarToggleBtn.innerHTML = mainContainer.classList.contains('sidebar-collapsed') ? '&gt;' : '&lt;'; }
    function toggleMobileOverlay() { controlsCard.classList.toggle('overlay-visible'); }
    function updateTranslationTitles() {
        translationElements.forEach(item => {
            const selectedOption = item.select.options[item.select.selectedIndex];
            item.title.textContent = (selectedOption && selectedOption.value) ? `${item.baseTitle} - [${selectedOption.text}]` : item.baseTitle;
        });
    }
    
    // --- Download Functions ---
    function getLogContent(logContainer) { return Array.from(logContainer.querySelectorAll('p')).map(p => p.textContent).join('\n'); }
    function downloadFile(blob, filename) {
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url; a.download = filename;
        document.body.appendChild(a); a.click();
        document.body.removeChild(a); URL.revokeObjectURL(url);
    }
    function handleDownload(event) {
        const button = event.currentTarget;
        const targetId = button.dataset.target;
        const logContainer = document.getElementById(targetId);
        const titleElement = button.parentElement.querySelector('h3');
        if (!logContainer || !titleElement) return;
        const content = getLogContent(logContainer);
        if (!content) { alert('다운로드할 내용이 없습니다.'); return; }
        const filename = titleElement.textContent.trim().replace(/[\s\[\]]/g, '_') + '.txt';
        const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
        downloadFile(blob, filename);
    }
    async function downloadAllLogs() {
        const filesToDownload = [];
        logWrappers.forEach((wrapper, index) => {
            if (!wrapper.classList.contains('hidden')) {
                const logContainer = logElements[index];
                const content = getLogContent(logContainer);
                if (content) {
                    const titleElement = wrapper.querySelector('h3');
                    const filename = titleElement.textContent.trim().replace(/[\s\[\]]/g, '_') + '.txt';
                    filesToDownload.push({ name: filename, content });
                }
            }
        });
        if (filesToDownload.length === 0) return;
        if (filesToDownload.length === 1) {
            const blob = new Blob([filesToDownload[0].content], { type: 'text/plain;charset=utf-8' });
            downloadFile(blob, filesToDownload[0].name);
        } else {
            const zip = new JSZip();
            filesToDownload.forEach(file => zip.file(file.name, file.content));
            const blob = await zip.generateAsync({ type: "blob" });
            downloadFile(blob, 'transcripts.zip');
        }
    }

    // --- Core Logic ---
    function logMessage(element, text) {
        if (!text && element.innerHTML === '') return;
        if (text === null || text === undefined) text = "";
        const logHeader = element.closest('.log-container-wrapper').querySelector('.log-header');
        if (element.children.length === 0 && text) { logHeader.classList.add('has-content'); }
        const p = document.createElement('p');
        p.textContent = text;
        element.appendChild(p);
        element.scrollTop = element.scrollHeight;
    }
    function clearLogs() { 
        logElements.forEach(el => {
            el.innerHTML = '';
            el.closest('.log-container-wrapper').querySelector('.log-header').classList.remove('has-content');
        });
    }
    function logSystemMessage(text) {
        const timestamp = new Date().toLocaleTimeString();
        systemLogTextarea.value += `[${timestamp}] ${text}\n`;
        systemLogTextarea.scrollTop = systemLogTextarea.scrollHeight;
    }
    function clearSystemLog() {
        systemLogTextarea.value = '';
    }
    function log(originalText, translations = []) {
        logMessage(logElements[0], originalText);
        logMessage(logElements[1], translations[0]);
        logMessage(logElements[2], translations[1]);
        logMessage(logElements[3], translations[2]);
    }
    async function listDevices() {
        try {
            await navigator.mediaDevices.getUserMedia({ audio: true });
            const devices = await navigator.mediaDevices.enumerateDevices();
            deviceSelect.innerHTML = "";
            devices.filter(d => d.kind === "audioinput").forEach(d => {
                const opt = document.createElement("option");
                opt.value = d.deviceId;
                opt.textContent = d.label || `마이크 (${d.deviceId.slice(0, 6)})`;
                deviceSelect.appendChild(opt);
            });
        } catch (e) { console.warn(e); }
    }
    const workletCode = `class DownTo16k extends AudioWorkletProcessor{process(e){let l=e[0]?.[0];if(l){let t=new Int16Array(Math.floor(l.length/3));for(let s=0,a=0;s<t.length;s++,a+=3)t[s]=32767*Math.max(-1,Math.min(1,l[a]));this.port.postMessage(t,[t.buffer])}return!0}}registerProcessor("down-to-16k",DownTo16k);`;
    function sendConfigToServer(persist) {
        if (!ws || ws.readyState !== 1) { alert("서버에 연결되지 않았습니다."); return; }
        try {
            const options = JSON.parse(configTextarea.value);
            ws.send(JSON.stringify({ type: "config", options, persist }));
            logSystemMessage(`Config sent (persist=${persist})`);
        } catch (e) {
            alert("잘못된 JSON 형식입니다: " + e.message);
        }
    }
    function sendTranslationConfig() {
        if (!ws || ws.readyState !== 1) return;
        const engine = translationEngineEl.value;
        const target_langs = translationElements.map(item => item.select.value).filter(lang => lang);
        const options = { translation: (engine && target_langs.length > 0) ? { engine, target_langs } : { engine: "" } };
        ws.send(JSON.stringify({ type: "config", options, persist: false }));
    }

    function sendKssConfig() {
        if (!ws || ws.readyState !== 1) return;
        const use_kss = useKssToggle.checked;
        const options = { processing: { use_kss: use_kss } };
        ws.send(JSON.stringify({ type: "config", options, persist: false }));
        logSystemMessage(`문장 인식(KSS) ${use_kss ? '활성화' : '비활성화'}`);
    }

    function sendInitialConfigs() {
        if (!ws || ws.readyState !== 1) return;

        const engine = translationEngineEl.value;
        const target_langs = translationElements.map(item => item.select.value).filter(lang => lang);
        const translationOptions = (engine && target_langs.length > 0) ? { engine, target_langs } : { engine: "" };

        const kssOptions = { use_kss: useKssToggle.checked };

        const options = {
            translation: translationOptions,
            processing: kssOptions
        };

        ws.send(JSON.stringify({ type: "config", options, persist: false }));
        logSystemMessage("초기 설정(번역, 문장인식)을 서버로 전송했습니다.");
    }
    
    async function cleanupResources() {
        if (rafId) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }
        if (ws) {
            ws.onopen = ws.onmessage = ws.onerror = ws.onclose = null;
            if (ws.readyState === WebSocket.OPEN || ws.readyState === WebSocket.CONNECTING) {
                ws.close();
            }
            ws = null;
        }
        // [수정] AudioContext를 먼저 닫아 리소스 해제 안정성 향상
        if (ac) {
            if (ac.state !== 'closed') {
                await ac.close().catch(e => { console.warn("Error closing AudioContext:", e); });
            }
            ac = null;
        }
        if (stream) {
            stream.getTracks().forEach(t => t.stop());
            stream = null;
        }
        document.getElementById('bar').style.width = "0%";
    }

    async function start() {
        await cleanupResources();

        btnStart.disabled = true;
        btnStop.disabled = false;
        btnStartMobile.disabled = true;
        btnStopMobile.disabled = false;

        bytesSent = 0; seq = 0; 
        
        clearLogs(); 
        clearSystemLog();

        if (controlsCard.classList.contains('overlay-visible')) { controlsCard.classList.remove('overlay-visible'); }
        ws = new WebSocket(wsUrlEl.value);
        ws.binaryType = "arraybuffer";
        
        ws.onopen = () => {
            logSystemMessage("WebSocket connected.");
            sendInitialConfigs();
        };
        ws.onclose = () => logSystemMessage("WebSocket disconnected.");
        ws.onerror = e => logSystemMessage("WebSocket error: " + (e?.message || "Unknown error"));
        
        ws.onmessage = e => {
            try {
                const msg = JSON.parse(e.data);
                if (msg.type === "info" || msg.type === "ack") {
                    logSystemMessage(msg.text);
                } else if (msg.type === "stt") {
                    log(msg.text, msg.translations);
                } else if (msg.type === "config" && msg.data) {
                    configTextarea.value = JSON.stringify(msg.data, null, 2);
                    if (msg.data && msg.data.processing) {
                        useKssToggle.checked = !!msg.data.processing.use_kss;
                    }
                    alert("서버의 현재 설정을 불러왔습니다.");
                    logSystemMessage("서버의 현재 설정을 불러왔습니다.");
                }
            } catch { console.error("Error parsing server message:", e.data); }
        };

        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: { deviceId: { exact: deviceSelect.value }, sampleRate: 48000, channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true }, video: false });
            ac = new(window.AudioContext || window.webkitAudioContext)({ sampleRate: 48000 });
            const blob = new Blob([workletCode], { type: 'application/javascript' });
            await ac.audioWorklet.addModule(URL.createObjectURL(blob));
            src = ac.createMediaStreamSource(stream);
            worklet = new AudioWorkletNode(ac, 'down-to-16k');
            worklet.port.onmessage = (e) => {
                if (!ws || ws.readyState !== 1) return;
                const pcm = new Int16Array(e.data);
                const header = new ArrayBuffer(4); new DataView(header).setUint32(0, seq++);
                const payload = new Uint8Array(header.byteLength + pcm.byteLength);
                payload.set(new Uint8Array(header), 0); payload.set(new Uint8Array(pcm.buffer), header.byteLength);
                ws.send(payload); bytesSent += payload.byteLength;
            };
            src.connect(worklet);
            const analyser = ac.createAnalyser(); analyser.fftSize = 1024; src.connect(analyser);
            const buf = new Float32Array(analyser.fftSize);
            const loop = () => {
                if (!ac || ac.state === 'closed') return;
                analyser.getFloatTimeDomainData(buf);
                const rms = Math.sqrt(buf.reduce((s, v) => s + v * v, 0) / buf.length);
                const db = 20 * Math.log10(Math.max(rms, 1e-9));
                document.getElementById('bar').style.width = Math.min(100, Math.max(0, (db + 60) * (100 / 60))) + "%";
                document.getElementById('stat').textContent = `Bytes Sent: ${(bytesSent / 1024).toFixed(1)} KB`;
                rafId = requestAnimationFrame(loop);
            };
            loop();
            logSystemMessage("음성 입력을 시작했습니다.");
        } catch (err) { 
            logSystemMessage("Error starting audio: " + err.message);
            await stop(false);
        }
    }
    
    async function stop(shouldDownload = true) {
        if (shouldDownload) {
            await downloadAllLogs();
        }
        
        await cleanupResources();

        btnStop.disabled = true;
        btnStart.disabled = false;
        btnStopMobile.disabled = true;
        btnStartMobile.disabled = false;

        logSystemMessage("중지되었습니다.");
    }

    // --- Initialization and Event Handling ---
    document.addEventListener('DOMContentLoaded', () => {
        const wsUrlInput = document.getElementById('wsUrl');
        const baseUrl = wsUrlInput.value;
        try {
            const params = new URLSearchParams(window.location.search);
            const userId = params.get('id');
            if (userId) {
                const newUrl = `${baseUrl}?id=${encodeURIComponent(userId)}`;
                wsUrlInput.value = newUrl;
                document.title = `${document.title} (ID: ${userId})`;
                console.log(`User ID found: ${userId}. Connecting to: ${newUrl}`);
            } else {
                console.log("No User ID found. Using default WebSocket URL.");
            }
        } catch (e) {
            console.error("Error processing URL parameters:", e);
        }

        listDevices(); 
        updateTranslationTitles();
        updateWindowsAndLayout();
        
        btnStart.onclick = start; 
        btnStop.onclick = () => stop(true);
        btnStartMobile.onclick = start;
        btnStopMobile.onclick = () => stop(true);

        sidebarToggleBtn.onclick = toggleSidebar;
        mobileControlsToggleBtn.onclick = toggleMobileOverlay;
        closeOverlayBtn.onclick = toggleMobileOverlay;

        toggleJsonConfigBtn.onclick = () => jsonConfigArea.classList.toggle('visible');
        btnGetConfig.onclick = () => {
            if (ws && ws.readyState === 1) ws.send(JSON.stringify({ type: 'get_config' }));
            else alert("서버에 먼저 연결해주세요.");
        };
        btnApplyConfig.onclick = () => sendConfigToServer(false);
        btnSaveConfig.onclick = () => sendConfigToServer(true);

        document.querySelectorAll('.download-btn').forEach(button => button.addEventListener('click', handleDownload));
        
        toggleCheckboxes.forEach((checkbox) => {
            checkbox.onchange = updateWindowsAndLayout;
        });
        
        const allSelects = [translationEngineEl, ...translationElements.map(item => item.select)];
        allSelects.forEach(el => {
            el.onchange = () => {
                sendTranslationConfig();
                if (el.id.startsWith('targetLanguage')) {
                    updateTranslationTitles();
                }
                updateWindowsAndLayout();
            };
        });
        
        useKssToggle.onchange = sendKssConfig;

        window.addEventListener('resize', () => {
            updateOutputGridLayout();
            if (window.innerWidth > W_BREAKPOINT && window.innerHeight > H_BREAKPOINT) {
                if (controlsCard.classList.contains('overlay-visible')) {
                    controlsCard.classList.remove('overlay-visible');
                }
            }
        });
    });
</script>
</body>
</html>