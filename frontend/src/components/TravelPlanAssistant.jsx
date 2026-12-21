import { lazy, Suspense, useEffect, useRef, useState } from 'react';
import { aiPlannerService } from '../services/aiPlannerService';
import Icon from './Icons';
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
const MAX_MESSAGE_LENGTH = 500;
const SUGGESTIONS = [
  'Gợi ý cách phân bố thời gian ngày 1',
  'Đề xuất địa điểm ăn trưa gần các điểm hiện có',
  'Nên đổi thứ tự các điểm trong plan này không?',
  'Thêm một địa điểm cà phê vào buổi chiều ngày 1',
];

export default function TravelPlanAssistant({ planId, planTitle }) {
  const [isOpen, setIsOpen] = useState(false);
  const [conversationId, setConversationId] = useState(null);
  const [messages, setMessages] = useState([]);
  const [draft, setDraft] = useState('');
  const [isLoadingConversation, setIsLoadingConversation] = useState(true);
  const [isSending, setIsSending] = useState(false);
  const [proposal, setProposal] = useState(null);
  const [isApplyingProposal, setIsApplyingProposal] = useState(false);
  const [error, setError] = useState('');
  const bottomRef = useRef(null);
  const inputRef = useRef(null);
  const activeRequestRef = useRef(null);
  const requestIdRef = useRef(0);
  const sendingRef = useRef(false);

  useEffect(() => {
    let active = true;
    aiPlannerService.planAssistant(planId)
      .then((result) => {
        if (!active) return;
        setConversationId(result.conversation_id);
        setMessages(result.messages ?? []);
        if (result.proposal) setProposal(result.proposal);
      })
      .catch((requestError) => {
        if (active) setError(requestError.message);
      })
      .finally(() => {
        if (active) setIsLoadingConversation(false);
      });

    return () => { active = false; };
  }, [planId]);

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
  }, [messages, isSending, error]);

  useEffect(() => {
    if (isOpen) inputRef.current?.focus();
  }, [isOpen]);

  useEffect(() => {
    if (!isOpen) return undefined;
    const closeOnEscape = (event) => {
      if (event.key === 'Escape') setIsOpen(false);
    };
    window.addEventListener('keydown', closeOnEscape);
    return () => window.removeEventListener('keydown', closeOnEscape);
  }, [isOpen]);

  useEffect(() => () => activeRequestRef.current?.abort(), []);

  const startNewChat = () => {
    requestIdRef.current += 1;
    activeRequestRef.current?.abort();
    activeRequestRef.current = null;
    sendingRef.current = false;
    setIsSending(false);
    setConversationId(null);
    setMessages([]);
    setDraft('');
    setError('');
    inputRef.current?.focus();
  };

  const sendMessage = async (value = draft) => {
    const message = value.trim();
    if (!planId || !message || sendingRef.current || proposal?.status === 'pending') return;

    const requestId = requestIdRef.current + 1;
    requestIdRef.current = requestId;
    const controller = new AbortController();
    activeRequestRef.current = controller;
    sendingRef.current = true;
    setIsSending(true);
    setDraft('');
    setError('');
    setMessages((current) => [...current, {
      id: `pending-${requestId}`,
      role: 'user',
      content: message,
    }]);

    try {
      const result = await aiPlannerService.sendPlanAssistant(
        planId,
        { conversation_id: conversationId, message },
        { signal: controller.signal },
      );
      if (requestId !== requestIdRef.current) return;
      setConversationId(result.conversation_id);
      setMessages((current) => [
        ...current.filter((item) => item.id !== `pending-${requestId}`),
        ...result.messages,
      ]);
      setProposal(result.proposal ?? null);
    } catch (requestError) {
      if (controller.signal.aborted || requestId !== requestIdRef.current) return;
      setMessages((current) => current.filter((item) => item.id !== `pending-${requestId}`));
      setError(requestError.message || 'Không thể kết nối với Cùng Đi AI. Vui lòng thử lại.');
    } finally {
      if (requestId === requestIdRef.current) {
        activeRequestRef.current = null;
        sendingRef.current = false;
        setIsSending(false);
      }
    }
  };

  const applyProposal = async () => {
    if (!proposal || isApplyingProposal) return;
    setIsApplyingProposal(true);
    setError('');
    try {
      await aiPlannerService.applyPlanAssistantProposal(planId, proposal.id);
      setProposal({ ...proposal, status: 'applied' });
      window.dispatchEvent(new Event('plan:updated'));
    } catch (requestError) {
      setError(requestError.message || 'Không thể áp dụng thay đổi AI.');
    } finally {
      setIsApplyingProposal(false);
    }
  };

  const undoProposal = async () => {
    if (!proposal || isApplyingProposal) return;
    setIsApplyingProposal(true);
    setError('');
    try {
      await aiPlannerService.undoPlanAssistantProposal(planId, proposal.id);
      setProposal(null);
      window.dispatchEvent(new Event('plan:updated'));
    } catch (requestError) {
      setError(requestError.message || 'Không thể hoàn tác thay đổi AI.');
    } finally {
      setIsApplyingProposal(false);
    }
  };

  const dismissProposal = async () => {
    if (!proposal || isApplyingProposal) return;
    setIsApplyingProposal(true);
    setError('');
    try {
      await aiPlannerService.dismissPlanAssistantProposal(planId, proposal.id);
      setProposal(null);
    } catch (requestError) {
      setError(requestError.message || 'Không thể bỏ đề xuất AI.');
    } finally {
      setIsApplyingProposal(false);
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
        <section className="travel-chatbot__panel" aria-label={`Trợ lý AI của plan ${planTitle || planId}`}>
          <header className="travel-chatbot__header">
            <span className="travel-chatbot__avatar" aria-hidden="true">
              <Icon name="compass" size={22} />
            </span>
            <div className="travel-chatbot__heading">
              <strong>Cùng Đi AI</strong>
              <span>Trợ lý riêng của plan này</span>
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

          <div
            className="travel-chatbot__messages"
            role="log"
            aria-live="polite"
            aria-relevant="additions"
          >
            {isLoadingConversation && (
              <p className="travel-chatbot__thinking" role="status">Đang tải hội thoại…</p>
            )}
            {!isLoadingConversation && messages.length === 0 && (
              <div className="travel-chatbot__welcome">
                <span className="travel-chatbot__welcome-icon" aria-hidden="true">
                  <Icon name="compass" size={24} />
                </span>
                <h2>Hỏi về plan này</h2>
                <p>AI có thể đề xuất thêm, sửa, xóa hoặc dời địa điểm/route. Bạn sẽ xem đề xuất và bấm Áp dụng trước khi plan thay đổi.</p>
                <div className="travel-chatbot__suggestions" aria-label="Câu hỏi gợi ý">
                  {SUGGESTIONS.map((suggestion) => (
                    <button
                      key={suggestion}
                      type="button"
                      disabled={isSending || proposal?.status === 'pending'}
                      onClick={() => sendMessage(suggestion)}
                    >
                      {suggestion}
                    </button>
                  ))}
                </div>
              </div>
            )}
            {messages.map((message) => (
              <div
                className={`travel-chatbot__message travel-chatbot__message--${message.role}`}
                key={message.id}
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
            ))}
            {proposal && (
              <section className="travel-chatbot__proposal" aria-label="Đề xuất thay đổi plan">
                <strong>{proposal.status === 'applied' ? 'Thay đổi AI đã áp dụng' : 'AI đề xuất thay đổi plan'}</strong>
                <p>{proposal.summary}</p>
                <ul className="travel-chatbot__proposal-list">
                  {proposal.operations.map((operation, index) => (
                    <li key={`${proposal.id}-${index}`}>
                      <span>{operation.preview || operation.type}</span>
                      {operation.location?.address && (
                        <small>{operation.location.address}</small>
                      )}
                      {operation.location?.source && (
                        <small>
                          {operation.location.source === 'osm'
                            ? 'Đã xác minh qua OpenStreetMap'
                            : operation.location.source === 'public'
                              ? 'Danh bạ địa điểm đã duyệt'
                              : 'Tọa độ nhập thủ công'}
                          {operation.location.lat != null && operation.location.lng != null
                            ? ` · ${operation.location.lat}, ${operation.location.lng}`
                            : ''}
                        </small>
                      )}
                    </li>
                  ))}
                </ul>
                <div className="travel-chatbot__proposal-actions">
                  {proposal.status === 'applied' ? (
                    <button type="button" className="travel-chatbot__proposal-apply" disabled={isApplyingProposal} onClick={undoProposal}>
                      {isApplyingProposal ? 'Đang hoàn tác...' : 'Hoàn tác'}
                    </button>
                  ) : (
                    <>
                      <button type="button" className="travel-chatbot__proposal-dismiss" disabled={isApplyingProposal} onClick={dismissProposal}>
                        Hủy đề xuất
                      </button>
                      <button type="button" className="travel-chatbot__proposal-apply" disabled={isApplyingProposal} onClick={applyProposal}>
                        {isApplyingProposal ? 'Đang áp dụng...' : 'Áp dụng thay đổi'}
                      </button>
                    </>
                  )}
                </div>
              </section>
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

          <form
            className="travel-chatbot__composer"
            onSubmit={(event) => {
              event.preventDefault();
              sendMessage();
            }}
          >
            <label className="travel-chatbot__sr-only" htmlFor={`travel-chatbot-input-${planId}`}>
              Nhập câu hỏi về plan
            </label>
            <textarea
              id={`travel-chatbot-input-${planId}`}
              ref={inputRef}
              value={draft}
              maxLength={MAX_MESSAGE_LENGTH}
              rows={1}
              placeholder="Hỏi Cùng Đi AI về plan này..."
              onChange={(event) => setDraft(event.target.value)}
              onKeyDown={handleKeyDown}
              disabled={isLoadingConversation || isSending || proposal?.status === 'pending'}
            />
            <button
              type="submit"
              aria-label="Gửi tin nhắn"
              disabled={isSending || isLoadingConversation || proposal?.status === 'pending' || !draft.trim()}
            >
              <Icon name="send" size={19} />
            </button>
            <span className="travel-chatbot__hint">Enter để gửi · Shift + Enter để xuống dòng</span>
          </form>
        </section>
      )}

      <button
        className={`travel-chatbot__launcher${isOpen ? ' is-open' : ''}`}
        type="button"
        aria-label={isOpen ? 'Đóng trợ lý AI của plan' : 'Mở trợ lý AI của plan'}
        aria-expanded={isOpen}
        onClick={() => setIsOpen((open) => !open)}
      >
        <Icon name={isOpen ? 'close' : 'comment'} size={23} />
        {!isOpen && <span>Cùng Đi AI</span>}
      </button>
    </div>
  );
}
