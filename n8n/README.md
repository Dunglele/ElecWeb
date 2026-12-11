# Hướng dẫn import Workflow Chatbot n8n cho ElecWeb HUIT

File workflow chuẩn để import: [`elecweb-huit-chatbot-workflow.json`](./elecweb-huit-chatbot-workflow.json)

## Các bước cài đặt trên n8n
1. Mở **n8n → Workflows → Add workflow → Menu (⋯) → Import from File...** và chọn `n8n/elecweb-huit-chatbot-workflow.json`.
2. Gắn **Credential** cho node **Google Gemini Chat Model** (chọn Google Gemini / PaLM API key của bạn; hoặc thay bằng OpenAI/Claude Chat Model nếu muốn).
3. Mở node **search_elecweb_catalog**:
   - Sửa `https://YOUR-VERCEL-DOMAIN.vercel.app` thành domain thực tế của web ElecWeb HUIT (hoặc đặt biến môi trường `ELECWEB_BASE_URL` trong n8n).
4. *(Khuyên dùng cho Production)* Bật **Header Auth** trên node **ElecWeb Webhook**:
   - Name: `X-N8N-Webhook-Secret`
   - Value: chuỗi bí mật trùng với biến `N8N_WEBHOOK_AUTH_TOKEN` trong `.env` / Vercel.
5. Bật trạng thái **Active** cho workflow, copy **Production URL** từ node **ElecWeb Webhook** và cấu hình vào `.env` / Vercel Environment Variables:
   ```dotenv
   N8N_CHATBOT_ENABLED=true
   N8N_WEBHOOK_URL="https://<your-n8n-host>/webhook/elecweb-huit-chatbot"
   N8N_WEBHOOK_AUTH_HEADER=X-N8N-Webhook-Secret
   N8N_WEBHOOK_AUTH_TOKEN="<chuoi-bi-mat>"
   ```
