import { useEffect, useRef, useState } from 'react';
import { planService } from '../services/planService';
import { aiPlannerService } from '../services/aiPlannerService';

const CATEGORY_LABELS = {
  di_chuyen: 'Di chuyển',
  noi_o: 'Nghỉ ngơi / lưu trú',
  an_uong: 'Ăn uống',
  ca_phe: 'Cà phê',
  vui_choi: 'Tham quan / vui chơi',
  mua_sam: 'Mua sắm',
};

const VND = new Intl.NumberFormat('vi-VN', {
  style: 'currency',
  currency: 'VND',
  maximumFractionDigits: 0,
});

export default function TravelPlanAssistant({ user }) {
  const [plans, setPlans] = useState([]);
  const [planId, setPlanId] = useState('');
  const [conversationId, setConversationId] = useState(null);
  const [messages, setMessages] = useState([]);
  const [proposal, setProposal] = useState(null);
  const [input, setInput] = useState('');
  const [isLoadingPlans, setIsLoadingPlans] = useState(true);
  const [isLoadingConversation, setIsLoadingConversation] = useState(false);
  const [isSending, setIsSending] = useState(false);
  const [isApplying, setIsApplying] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const messagesEndRef = useRef(null);

  useEffect(() => {
    let active = true;
    planService.mine()
      .then(({ created = [] }) => {
        if (active) setPlans(created.filter((plan) => plan.status !== 'deleted'));
      })
      .catch((requestError) => {
        if (active) setError(requestError.message);
      })
      .finally(() => {
        if (active) setIsLoadingPlans(false);
      });

    return () => { active = false; };
  }, [user?.id]);

  useEffect(() => {
    if (!planId) {
      return undefined;
    }

    let active = true;
    aiPlannerService.planAssistant(planId)
      .then((result) => {
        if (!active) return;
        setConversationId(result.conversation_id);
        setMessages(result.messages);
        setProposal(result.proposal);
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
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
  }, [messages, proposal]);

  const sendMessage = async (event) => {
    event.preventDefault();
    const content = input.trim();
    if (!planId || !content || isSending || isApplying) return;

    setInput('');
    setError('');
    setNotice('');
    setMessages((current) => [...current, {
      id: `pending-${Date.now()}`,
      role: 'user',
      content,
    }]);
    setIsSending(true);

    try {
      const result = await aiPlannerService.sendPlanAssistant(planId, {
        conversation_id: conversationId,
        message: content,
      });
      setConversationId(result.conversation_id);
      setMessages((current) => [
        ...current.filter((message) => !String(message.id).startsWith('pending-')),
        ...result.messages,
      ]);
      setProposal(result.proposal);
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setIsSending(false);
    }
  };

  const changePlan = (nextPlanId) => {
    setPlanId(nextPlanId);
    setConversationId(null);
    setMessages([]);
    setProposal(null);
    setInput('');
    setIsLoadingConversation(Boolean(nextPlanId));
    setError('');
    setNotice('');
  };

  const startNewConversation = async () => {
    if (proposal && planId) {
      setIsApplying(true);
      try {
        await aiPlannerService.dismissPlanProposal(planId, proposal.id);
      } catch (requestError) {
        setError(requestError.message);
        setIsApplying(false);
        return;
      }
      setIsApplying(false);
    }
    setConversationId(null);
    setMessages([]);
    setProposal(null);
    setInput('');
    setError('');
    setNotice('');
  };

  const applyProposal = async () => {
    if (!proposal || proposal.is_stale || isApplying) return;

    setIsApplying(true);
    setError('');
    setNotice('');
    try {
      const applied = await aiPlannerService.applyPlanProposal(planId, proposal.id);
      setProposal(null);
      const warnings = [];
      if (applied.route_distance_warning) warnings.push('không tính lại được quãng đường');
      if (applied.notification_warning) warnings.push('không gửi được thông báo cho thành viên');
      setNotice([
        'Đã áp dụng thay đổi vào plan. Chi phí thực tế và dữ liệu thành viên được giữ nguyên.',
        ...(warnings.length ? [`Lưu ý: ${warnings.join(' và ')}.`] : []),
      ].join(' '));
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setIsApplying(false);
    }
  };

  const dismissProposal = async () => {
    if (!proposal || isApplying) return;

    setIsApplying(true);
    setError('');
    try {
      await aiPlannerService.dismissPlanProposal(planId, proposal.id);
      setProposal(null);
      setNotice('Đã bỏ qua đề xuất. Plan chưa bị thay đổi.');
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setIsApplying(false);
    }
  };

  return (
    <section className="travel-plan-assistant" aria-label="Chỉnh sửa plan bằng AI">
      <div className="travel-plan-assistant__selector">
        <label htmlFor="travel-plan-assistant-plan">Chọn plan của bạn</label>
        <select
          id="travel-plan-assistant-plan"
          value={planId}
          onChange={(event) => changePlan(event.target.value)}
          disabled={isLoadingPlans || isSending || isApplying}
        >
          <option value="">
            {isLoadingPlans ? 'Đang tải plan...' : plans.length ? 'Chọn plan cần chỉnh sửa' : 'Bạn chưa có plan'}
          </option>
          {plans.map((plan) => (
            <option key={plan.id} value={plan.id}>
              {plan.title} · {plan.destination || plan.destination_name}
            </option>
          ))}
        </select>
        {planId && (
          <button type="button" onClick={startNewConversation} disabled={isSending || isApplying}>
            Cuộc trò chuyện mới
          </button>
        )}
      </div>

      {error && !planId && <p className="travel-chatbot__error" role="alert">{error}</p>}
      {!error && !planId && !isLoadingPlans && plans.length === 0 && (
        <p className="travel-smart-plan__notice">
          Tạo plan trước, hoặc chọn plan bạn đang là Trưởng nhóm để nhờ AI chỉnh lịch trình.
        </p>
      )}

      {planId && (
        <>
          <p className="travel-plan-assistant__privacy">
            Chỉ Trưởng nhóm mới được áp dụng. AI không sửa chi phí thực tế, thành viên hoặc thông tin cơ bản của plan.
            Nên có ngày bắt đầu để AI lưu khung giờ cụ thể.
          </p>

          <div className="travel-plan-assistant__messages" aria-live="polite">
            {isLoadingConversation && <p className="travel-smart-plan__status">Đang tải hội thoại…</p>}
            {!isLoadingConversation && messages.length === 0 && (
              <p className="travel-plan-assistant__empty">
                Ví dụ: “Dời hoạt động ngoài trời sang buổi sáng, thêm một điểm ăn trưa gần đó và giảm chi phí.”
              </p>
            )}
            {messages.map((message) => (
              <article
                className={`travel-plan-assistant__message travel-plan-assistant__message--${message.role}`}
                key={message.id}
              >
                <strong>{message.role === 'user' ? 'Bạn' : 'Cùng Đi AI'}</strong>
                <p>{message.content}</p>
              </article>
            ))}
            {isSending && <p className="travel-smart-plan__status" role="status">Cùng Đi AI đang xem lịch trình…</p>}
            <div ref={messagesEndRef} />
          </div>

          {proposal && (
            <section className="travel-plan-assistant__proposal" aria-label="Đề xuất thay đổi plan">
              <header>
                <div>
                  <span className="travel-smart-plan__eyebrow">ĐỀ XUẤT CHỜ XÁC NHẬN</span>
                  <h3>Xem lại lịch trình trước khi áp dụng</h3>
                </div>
              </header>
              {proposal.is_stale && (
                <p className="travel-chatbot__error" role="alert">
                  Plan đã thay đổi từ lúc tạo đề xuất. Hãy nhắn AI xem lại trước khi áp dụng.
                </p>
              )}
              {proposal.days.map((day) => (
                <article className="travel-plan-assistant__day" key={day.day_number}>
                  <h4>Ngày {day.day_number}</h4>
                  {day.items.length === 0 ? (
                    <p>Chưa có hoạt động.</p>
                  ) : (
                    <ol>
                      {day.items.map((item, index) => (
                        <li key={`${item.item_id ?? 'new'}-${item.location_id}-${index}`}>
                          <span>{item.time || 'Chưa xếp giờ'}</span>
                          <div>
                            <strong>{item.name}</strong>
                            <small>{CATEGORY_LABELS[item.category]} · {VND.format(item.estimated_cost)} / người</small>
                            {item.address && <small>{item.address}</small>}
                            {item.note && <small>{item.note}</small>}
                            {item.is_new && <em>Địa điểm mới trong danh bạ</em>}
                            {!item.is_new && item.is_changed && <em>Đã điều chỉnh</em>}
                          </div>
                        </li>
                      ))}
                    </ol>
                  )}
                </article>
              ))}
              {proposal.removed.length > 0 && (
                <div className="travel-plan-assistant__removed">
                  <strong>Sẽ xóa khỏi lịch trình</strong>
                  <ul>{proposal.removed.map((item) => <li key={item.item_id}>{item.name}</li>)}</ul>
                  <small>Địa điểm có chi phí thực tế hoặc dữ liệu chia chi phí sẽ không thể xóa.</small>
                </div>
              )}
              <div className="travel-plan-assistant__actions">
                <button type="button" onClick={applyProposal} disabled={isApplying || proposal.is_stale}>
                  {isApplying ? 'Đang áp dụng...' : 'Áp dụng vào plan'}
                </button>
                <button type="button" onClick={dismissProposal} disabled={isApplying}>
                  Bỏ qua
                </button>
              </div>
            </section>
          )}

          {error && <p className="travel-chatbot__error" role="alert">{error}</p>}
          {notice && <p className="travel-smart-plan__notice" role="status">{notice}</p>}

          <form className="travel-plan-assistant__form" onSubmit={sendMessage}>
            <label htmlFor="travel-plan-assistant-message">Mô tả thay đổi bạn muốn</label>
            <textarea
              id="travel-plan-assistant-message"
              rows="2"
              maxLength={500}
              value={input}
              onChange={(event) => setInput(event.target.value)}
              onKeyDown={(event) => {
                if (event.key === 'Enter' && !event.shiftKey) {
                  event.preventDefault();
                  event.currentTarget.form?.requestSubmit();
                }
              }}
              placeholder="Ví dụ: thêm địa điểm ăn trưa gần các điểm tham quan ngày 1..."
              disabled={isLoadingConversation || isSending || isApplying}
              required
            />
            <button type="submit" disabled={!input.trim() || isLoadingConversation || isSending || isApplying}>
              {isSending ? 'Đang gửi...' : 'Gửi yêu cầu'}
            </button>
            <small>Enter để gửi · Shift + Enter để xuống dòng</small>
          </form>
        </>
      )}
    </section>
  );
}
