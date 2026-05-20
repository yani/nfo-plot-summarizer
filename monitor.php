<?php

function logOut($message)
{
    $date = date('Y-m-d H:i:s');
    echo "[$date] $message\n";
}

function cleanLlmText($text)
{
    $text = trim($text);
    $text = preg_replace('/\s+([.,!?])/', '$1', $text);
    $text = ucfirst($text);
    $text = preg_replace_callback('/([.!?]\s+)([a-z])/', function ($matches) {
        return $matches[1] . strtoupper($matches[2]);
    }, $text);
    return $text;
}

$mediaDir = getenv('MEDIA_DIR') ?: '/media';
$instruction = getenv('PLOT_SUMMARIZE_INSTRUCTION') ?: "Summarize:";
$sleepTime = (int)getenv('SLEEP_TIME') ?: 300;

$dbPath = rtrim($mediaDir, '/') . '/.nfo_summarized.sqlite';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE IF NOT EXISTS processed (filepath TEXT PRIMARY KEY)");

$sleepTimeMinutes = round($sleepTime / 60, 2);
logOut("Daemon started. Monitoring $mediaDir every {$sleepTimeMinutes} minutes.");

while (true) {
    try {
        if (!is_dir($mediaDir)) {
            throw new Exception("Media directory $mediaDir does not exist or is not mounted.");
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($mediaDir));
        $queue = [];

        // PHASE 1: Scan and build a queue
        foreach ($iterator as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'nfo') {
                $filepath = $file->getPathname();

                $stmt = $db->prepare("SELECT 1 FROM processed WHERE filepath = ?");
                $stmt->execute([$filepath]);
                if ($stmt->fetch()) continue;

                $xmlContent = file_get_contents($filepath);
                if ($xmlContent === false) continue;

                $xml = @simplexml_load_string($xmlContent);
                if ($xml === false) continue;

                if (isset($xml->llm_summary) && (string)$xml->llm_summary === 'true') {
                    $db->prepare("INSERT INTO processed (filepath) VALUES (?)")->execute([$filepath]);
                    continue;
                }

                if (isset($xml->plot) && !empty(trim((string)$xml->plot))) {
                    $queue[] = $filepath;
                } else {
                    $db->prepare("INSERT INTO processed (filepath) VALUES (?)")->execute([$filepath]);
                }
            }
        }

        // PHASE 2: Process the queue with Handshake
        if (!empty($queue)) {
            $count = count($queue);
            logOut("Found $count new NFO(s). Spinning up LLM...");

            $descriptorspec = [
                0 => ["pipe", "r"], // stdin
                1 => ["pipe", "w"], // stdout
                2 => ["pipe", "w"]  // stderr
            ];

            $process = proc_open('python3 /app/summarize.py', $descriptorspec, $pipes);

            if (is_resource($process)) {
                $engineReady = false;

                // Wait for the initialization handshake
                while ($line = fgets($pipes[1])) {
                    $msg = json_decode(trim($line), true);

                    if (isset($msg['status'])) {
                        if ($msg['status'] === 'downloading') {
                            logOut("Model '{$msg['model']}' not found locally. Downloading (this will take a moment)...");
                        } elseif ($msg['status'] === 'ready') {
                            $engineReady = true;
                            break; // Exit the handshake loop and start sending files
                        }
                    } elseif (isset($msg['error'])) {
                        logOut("Fatal engine error: " . $msg['error']);
                        break;
                    }
                }

                // If the engine booted successfully, process the queue
                if ($engineReady) {
                    foreach ($queue as $filepath) {
                        $xmlContent = file_get_contents($filepath);
                        $xml = simplexml_load_string($xmlContent);
                        $plot = (string)$xml->plot;

                        logOut("Summarizing: $filepath");

                        $inputPayload = json_encode(['instruction' => $instruction, 'text' => $plot]) . "\n";
                        fwrite($pipes[0], $inputPayload);

                        $output = fgets($pipes[1]);

                        if ($output) {
                            $result = json_decode($output, true);

                            if (isset($result['summary']) && !empty($result['summary'])) {
                                $xml->plot = cleanLlmText($result['summary']);
                                $xml->addChild('summarizedByLLM', 'true');
                                $xml->addChild('originalPlot', htmlspecialchars($plot));

                                $dom = new DOMDocument('1.0');
                                $dom->preserveWhiteSpace = false;
                                $dom->formatOutput = true;
                                $dom->loadXML($xml->asXML());
                                $dom->save($filepath);

                                $db->prepare("INSERT INTO processed (filepath) VALUES (?)")->execute([$filepath]);
                                logOut("Success: Re-wrote $filepath");
                            } else if (isset($result['error'])) {
                                logOut("Error summarizing $filepath: " . $result['error']);
                            }
                        }
                    }
                }

                // Shut down
                fclose($pipes[0]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);

                logOut("Finished queue. LLM engine shut down. RAM freed.");
            }
        }
    } catch (Exception $e) {
        logOut("Exception during scan: " . $e->getMessage());
    }

    sleep($sleepTime);
}
