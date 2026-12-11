<?php

/*
| SoldSolo's MCP server for AI assistants (Sprint 16.3). It is switched on and off by the super
| admin (settings: mcp.enabled). Browser calls are only accepted from these sites and their
| subdomains, to stop other web pages using a visitor's browser to reach it.
*/

return [
    'allowed_origin_hosts' => array_filter(explode(',', (string) env('MCP_ALLOWED_ORIGINS', 'chatgpt.com,openai.com,claude.ai,anthropic.com'))),
];
