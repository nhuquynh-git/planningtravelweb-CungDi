import { api } from './api';

function unwrap(response) {
  if (response.status !== 'success') {
    throw new Error(response.message || 'Không thể xử lý lịch trình đã lưu.');
  }
  return response.data;
}

export const aiPlannerService = {
  generate: async (payload, options = {}) => {
    const response = await api.post('/ai/planner', payload, options);
    if (!response.success || !response.itinerary) {
      throw new Error(response.message || 'AI chưa thể tạo lịch trình. Vui lòng thử lại.');
    }
    return response;
  },
  drafts: async () => unwrap(await api.get('/ai/planner/drafts')),
  draft: async (id) => unwrap(await api.get(`/ai/planner/drafts/${id}`)),
  saveDraft: async (payload) => unwrap(await api.post('/ai/planner/drafts', payload)),
  updateDraft: async (id, payload) => unwrap(await api.put(`/ai/planner/drafts/${id}`, payload)),
  discardDraft: async (id) => unwrap(await api.delete(`/ai/planner/drafts/${id}`)),
  planAssistant: async (planId) => unwrap(await api.get(`/ai/plans/${planId}/assistant`)),
  sendPlanAssistant: async (planId, payload, options = {}) => unwrap(await api.post(`/ai/plans/${planId}/assistant`, payload, options)),
  applyPlanAssistantProposal: (planId, proposalId) =>
    unwrap(api.post(`/ai/plans/${planId}/assistant/proposals/${proposalId}/apply`, {})),
  dismissPlanAssistantProposal: (planId, proposalId) =>
    unwrap(api.post(`/ai/plans/${planId}/assistant/proposals/${proposalId}/dismiss`, {})),
  undoPlanAssistantProposal: (planId, proposalId) =>
    unwrap(api.post(`/ai/plans/${planId}/assistant/proposals/${proposalId}/undo`, {})),
};
