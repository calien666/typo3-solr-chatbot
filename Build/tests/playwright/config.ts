export default {
  // For the sake of using relative urls in page.goto('module/web/layout') the trailing slash is needed
  baseUrl: process.env.PLAYWRIGHT_BASE_URL || 'http://web:80/typo3/',
  login: {
    // Created by Build/Scripts/setupAcceptanceComposer.sh
    admin: {
      username: process.env.PLAYWRIGHT_BACKEND_ADMIN_USERNAME || 'admin',
      password: process.env.PLAYWRIGHT_BACKEND_ADMIN_PASSWORD || 'SolrChatbot-Test-123!'
    }
  }
};
