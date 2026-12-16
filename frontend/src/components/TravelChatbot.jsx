import { lazy, Suspense, useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import Icon from './Icons';
import TravelSmartPlan from './TravelSmartPlan';
import './TravelChatbot.css';

const loadMarkdownReply = async () => {
  const [markdownModule, gfmModule] = await Promise.all([
    import('react-markdown'),
    import('remark-gfm'),
  ]);
  const ReactMarkdown = markdownModule.default;
  const remarkGfm = gfmModule.default;

  function MarkdownReply({ content }) {
    return <ReactMarkdown remarkPlugins={[remarkGfm]}>{content}</ReactMarkdown>;
  }

  return { default: MarkdownReply };
};

const MarkdownReply = lazy(loadMarkdownReply);
const MAX_MESSAGE_LENGTH = 2000;
const SUGGESTIONS = [
  'Gợi ý địa điểm du lịch gần TP.HCM',
  'Tôi muốn đi Đà Lạt 3 ngày 2 đêm',
  'Du lịch Nha Trang cần bao nhiêu tiền?',
  'Địa điểm nào phù hợp để đi cùng bạn bè?',
  'Gợi ý những địa điểm du lịch nổi tiếng tại Việt Nam',
];

export default function TravelChatbot() {
  const { user } = useAuth();

  return <TravelChatbotPanel key={user?.id ?? 'guest'} user={user} />;
}

function TravelChatbotPanel({ user }) {
  const navigate = useNavigate();
  const [isOpen, setIsOpen] = useState(false);
  const [mode, setMode] = useState('chat');
  const [plannerOpened, setPlannerOpened] = useState(false);
  const [plannerVersion, setPlannerVersion] = useState(0);
  const [draft, setDraft] = useState('');
  const [messages, setMessages] = useState([]);
  const [history, setHistory] = useState([]);
  const [isSending, setIsSending] = useState(false);
  const [error, setError] = useState('');
  const bottomRef = useRef(null);
  const inputRef = useRef(null);
  const activeRequestRef = useRef(null);
  const requestIdRef = useRef(0);
  const sendingRef = useRef(false);

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
  }, [messages, isSending, error]);

  useEffect(() => {
    if (isOpen) inputRef.current?.focus();
  }, [isOpen]);

  useEffect(() => () => activeRequestRef.current?.abort(), []);

  useEffect(() => {
    if (!isOpen) return undefined;
    const closeOnEscape = (event) => {
      if (event.key === 'Escape') setIsOpen(false);
    };
    window.addEventListener('keydown', closeOnEscape);
    return () => window.removeEventListener('keydown', closeOnEscape);
  }, [isOpen]);

  const startNewChat = () => {
    requestIdRef.current += 1;
    activeRequestRef.current?.abort();
    activeRequestRef.current = null;
    sendingRef.current = false;
    setIsSending(false);
    setMessages([]);
    setHistory([]);
    setDraft('');
    setError('');
    setMode('chat');
    setPlannerVersion((current) => current + 1);
    inputRef.current?.focus();
  };

  const sendMessage = async (value = draft) => {
    const message = value.trim();
    if (!user?.id || !message || sendingRef.current) return;

    const requestId = requestIdRef.current + 1;
    requestIdRef.current = requestId;
    const controller = new AbortController();
    activeRequestRef.current = controller;
    sendingRef.current = true;
    setIsSending(true);
    setDraft('');
    setError('');
    setMessages((current) => [...current, { role: 'user', content: message }]);

    try {
      const result = await api.post(
        'ai/chat',
        { message, history: history.slice(-10) },
        { signal: controller.signal },
      );

      if (requestId !== requestIdRef.current) return;
      if (!result.success || typeof result.reply !== 'string' || !result.reply.trim()) {
        throw new Error(result.message || 'AI chưa thể trả lời. Vui lòng thử lại.');
      }

      const reply = result.reply.trim();
      setMessages((current) => [...current, { role: 'assistant', content: reply }]);
      setHistory((current) => [
        ...current,
        { role: 'user', content: message },
        { role: 'assistant', content: reply },
      ].slice(-10));
    } catch (requestError) {
      if (controller.signal.aborted || requestId !== requestIdRef.current) return;
      setError(requestError.message || 'Không thể kết nối với Cùng Đi AI. Vui lòng thử lại.');
    } finally {
      if (requestId === requestIdRef.current) {
        activeRequestRef.current = null;
        sendingRef.current = false;
        setIsSending(false);
      }
    }
  };

  const handleKeyDown = (event) => {
    if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
      event.preventDefault();
      sendMessage();
    }
  };

  return (
    <div className="travel-chatbot">
      {isOpen && (
        <section className="travel-chatbot__panel" aria-label="Trò chuyện với Cùng Đi AI">
          <header className="travel-chatbot__header">
            <span className="travel-chatbot__avatar" aria-hidden="true">
              <Icon name="compass" size={22} />
            </span>
            <div className="travel-chatbot__heading">
              <strong>Cùng Đi AI</strong>
              <span>Trợ lý du lịch của bạn</span>
            </div>
            <button
              className="travel-chatbot__icon-button"
              type="button"
              aria-label="Tạo cuộc trò chuyện mới"
              title="Cuộc trò chuyện mới"
              onClick={startNewChat}
            >
              <Icon name="plus" />
            </button>
            <button
              className="travel-chatbot__icon-button"
              type="button"
              aria-label="Đóng chatbot"
              onClick={() => setIsOpen(false)}
            >
              <Icon name="close" />
            </button>
          </header>

          {user?.id ? (
            <>
          <div className="travel-chatbot__tabs" role="tablist" aria-label="Chế độ trợ lý">
            <button
              id="travel-chatbot-tab-chat"
              type="button"
              role="tab"
              aria-selected={mode === 'chat'}
              aria-controls="travel-chatbot-panel-chat"
              onClick={() => setMode('chat')}
            >
              Trò chuyện
            </button>
            <button
              id="travel-chatbot-tab-planner"
              type="button"
              role="tab"
              aria-selected={mode === 'planner'}
              aria-controls="travel-chatbot-panel-planner"
              onClick={() => {
                setPlannerOpened(true);
                setMode('planner');
              }}
            >
              <Icon name="calendar" size={16} />
              Smart Plan
            </button>
          </div>

          <div
            id="travel-chatbot-panel-chat"
            className="travel-chatbot__messages"
            role="tabpanel"
            aria-labelledby="travel-chatbot-tab-chat"
            aria-live="polite"
            aria-relevant="additions"
            hidden={mode !== 'chat'}
          >
                {messages.length === 0 ? (
                  <div className="travel-chatbot__welcome">
                    <span className="travel-chatbot__welcome-icon" aria-hidden="true">
                      <Icon name="compass" size={24} />
                    </span>
                    <h2>Chuyến đi tiếp theo của bạn là gì?</h2>
                    <p>Mình có thể giúp bạn chọn điểm đến, lên lịch trình và dự trù chi phí.</p>
                    <div className="travel-chatbot__suggestions" aria-label="Câu hỏi gợi ý">
                      {SUGGESTIONS.map((suggestion) => (
                        <button
                          key={suggestion}
                          type="button"
                          disabled={isSending}
                          onClick={() => sendMessage(suggestion)}
                        >
                          {suggestion}
                        </button>
                      ))}
                    </div>
                  </div>
                ) : (
                  messages.map((message, index) => (
                    <div
                      className={`travel-chatbot__message travel-chatbot__message--${message.role}`}
                      key={`${message.role}-${index}`}
                    >
                      {message.role === 'assistant' && (
                        <span className="travel-chatbot__message-mark" aria-hidden="true">
                          <Icon name="compass" size={16} />
                        </span>
                      )}
                      {message.role === 'assistant' ? (
                        <div className="travel-chatbot__message-content">
                          <Suspense fallback={<p>{message.content}</p>}>
                            <MarkdownReply content={message.content} />
                          </Suspense>
                        </div>
                      ) : (
                        <p>{message.content}</p>
                      )}
                    </div>
                  ))
                )}
                {isSending && (
                  <div className="travel-chatbot__thinking" role="status">
                    <span aria-hidden="true"><i /><i /><i /></span>
                    Cùng Đi AI đang suy nghĩ…
                  </div>
                )}
                {error && <p className="travel-chatbot__error" role="alert">{error}</p>}
                <div ref={bottomRef} />
          </div>

          <div
            id="travel-chatbot-panel-planner"
            className="travel-chatbot__messages travel-chatbot__messages--planner"
            role="tabpanel"
            aria-labelledby="travel-chatbot-tab-planner"
            hidden={mode !== 'planner'}
          >
            {plannerOpened && <TravelSmartPlan key={plannerVersion} />}
          </div>

          {mode === 'chat' && (
            <form
              className="travel-chatbot__composer"
              onSubmit={(event) => {
                event.preventDefault();
                sendMessage();
              }}
            >
              <label className="travel-chatbot__sr-only" htmlFor="travel-chatbot-input">
                Nhập câu hỏi du lịch
              </label>
              <textarea
                id="travel-chatbot-input"
                ref={inputRef}
                value={draft}
                maxLength={MAX_MESSAGE_LENGTH}
                rows={1}
                placeholder="Hỏi Cùng Đi AI điều bạn đang tìm..."
                onChange={(event) => setDraft(event.target.value)}
                onKeyDown={handleKeyDown}
              />
              <button
                type="submit"
                aria-label="Gửi tin nhắn"
                disabled={isSending || !draft.trim()}
              >
                <Icon name="send" size={19} />
              </button>
              <span className="travel-chatbot__hint">Enter để gửi · Shift + Enter để xuống dòng</span>
            </form>
          )}
            </>
          ) : (
            <div className="travel-smart-plan__login" role="status">
              <p>Đăng nhập để sử dụng Chatbox AI và Smart Plan.</p>
              <button type="button" onClick={() => navigate('/login')}>Đăng nhập</button>
            </div>
          )}
        </section>
      )}

      <button
        className={`travel-chatbot__launcher${isOpen ? ' is-open' : ''}`}
        type="button"
        aria-label={isOpen ? 'Đóng Cùng Đi AI' : 'Mở Cùng Đi AI'}
        aria-expanded={isOpen}
        onClick={() => setIsOpen((open) => !open)}
      >
        <Icon name={isOpen ? 'close' : 'comment'} size={23} />
        {!isOpen && <span>Cùng Đi AI</span>}
      </button>
    </div>
  );
}
