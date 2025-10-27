<?php declare(strict_types=1);

namespace Qualitus\QkiPrototype\Service;

use Base3\Api\IClassMap;
use Base3\Api\IOutput;
use Base3\Api\IRequest;
use MissionBay\Api\IAgentContextFactory;
use MissionBay\Api\IAgentFlowFactory;
use MissionBay\Api\IAgentMemory;

class Base3ChatbotService implements IOutput {

	private string $namespace = 'base3chatbot';

        public function __construct(
                private readonly IRequest $request,
                private readonly IClassMap $classmap,
                private readonly IAgentContextFactory $contextFactory,
                private readonly IAgentFlowFactory $flowFactory
        ) {}

	// Implementation of IBase

	public static function getName(): string {
		return 'base3chatbotservice';
	}

	// Implementation of IOutput

	public function getOutput($out = "html") {

                // base prompt
                if ($this->request->get('baseprompt') !== null) return $this->getBasePrompt();

                // chat message
                if ($this->request->request('prompt') !== null) return $this->getAgentResponse();

                // feedback (like/dislike/reload etc.)
                if ($this->request->post('feedback') !== null) return $this->handleFeedback();

                return '';
	}

	public function getHelp() {
		return 'This is the service endpoint for the BASE3 Chatbot.';
	}

	// Private methods

	private function getBasePrompt(): string {
		$json = file_get_contents(DIR_COMPONENTS . 'Qualitus/QkiPrototype/local/Base3Chatbot/baseprompt.json');
		$prompts = json_decode($json);
		return $prompts[array_rand($prompts)];
	}

        private function getAgentResponse(): string {
                $context = $this->contextFactory->createContext();

                $flowJson = file_get_contents(DIR_COMPONENTS . 'Qualitus/QkiPrototype/local/Base3Chatbot/agentflow.json');
                $flowConfig = json_decode($flowJson, true);
                if (!$flowConfig) {
                        return json_encode([
                                'id' => uniqid('msg_', true),
                                'type' => 'error',
                                'text' => 'Invalid flow JSON.',
                                'html' => '<pre>Invalid flow JSON.</pre>',
                                'markdown' => '`Invalid flow JSON.`',
                                'meta' => [
                                        'error' => 'Invalid flow JSON',
                                        'timestamp' => gmdate('c')
                                ]
                        ], JSON_UNESCAPED_UNICODE);
                }

                $flow = $this->flowFactory->createFromArray("strictflow", $flowConfig, $context);

                $systemPrompt = file_get_contents(DIR_COMPONENTS . 'Qualitus/QkiPrototype/local/Base3Chatbot/systemprompt.txt');
                $userPrompt = $this->request->request('prompt');

                $inputData = [ 'system' => $systemPrompt, 'user' => $userPrompt ];

                $outputs = $flow->run($inputData);

                // Defaults
                $message = [
                        'id'        => uniqid('msg_', true),
                        'role'      => 'assistant',
                        'content'   => '[No output from flow]',
                        'timestamp' => gmdate('c'),
                        'feedback'  => null
                ];
                $error = null;

                if (!empty($outputs['assistent']['message'])) {
                        $message = $outputs['assistent']['message'];
                        if (!empty($outputs['assistent']['error'])) {
                                $error = $outputs['assistent']['error'];
                                $message['content'] .= ' [ERROR] ' . $error;
                        }
                }

                // Response wrapper for frontend
                $responseObj = [
                        'id' => $message['id'],
                        'type' => 'chat_response',
                        'text' => $message['content'],
                        'html' => '<p>' . nl2br(htmlspecialchars($message['content'])) . '</p>',
                        'markdown' => $message['content'],
                        'meta' => [
                                'error' => $error,
                                'timestamp' => $message['timestamp'],
                                'nodeid' => 'assistent'
                        ]
                ];

                return json_encode($responseObj, JSON_UNESCAPED_UNICODE);
	}

        private function handleFeedback(): string {
                $feedbackType = $this->request->post('feedback');
                $messageId = $this->request->post('messageid') ?? null;

                $nodeId = 'assistent';
                $namespace = $this->namespace;

                $success = false;
                $status = 'not_found';

                $feedback = null;
                if ($feedbackType == 'like') $feedback = 'Das ist äußerst hilfreich!';
                if ($feedbackType == 'dislike') $feedback = 'Das ist absolut nicht hilfreich!';

                // try to set feedback in memory
                if ($messageId) {
                        /** @var IAgentMemory $memory */
                        $memory = $this->classmap->getInstanceByInterfaceName(IAgentMemory::class, 'databasememoryagentresource');
                        if ($memory) {
                                $memory->setConfig([ 'namespace' => [ 'mode' => 'fixed', 'value' => $namespace ] ]);
                                $success = $memory->setFeedback($nodeId, $messageId, $feedback);
                                $status = $success ? 'updated' : 'not_found';
                        } else {
                                $status = 'no_memory';
                        }
                } else {
                        $status = 'missing_messageid';
                }

                $response = [
                        'id' => $messageId ?: uniqid('msg_', true),
                        'type' => 'feedback_ack',
                        'feedback' => $feedbackType,
                        'status' => $status,
                        'meta' => [
                                'timestamp' => gmdate('c'),
                                'nodeid' => $nodeId
                        ]
                ];

                return json_encode($response, JSON_UNESCAPED_UNICODE);
        }
}
