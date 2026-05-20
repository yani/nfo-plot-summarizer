import sys
import os
import json
import warnings
from transformers import pipeline, AutoConfig

# Suppress HuggingFace warnings for cleaner Docker logs
warnings.filterwarnings("ignore")

def main():
    model_name = os.environ.get('LLM_MODEL', 't5-small')

    try:
        # Step 1: Check if the model is already cached locally
        try:
            # Try to load the config offline. If it fails, it's not downloaded yet.
            AutoConfig.from_pretrained(model_name, local_files_only=True)
        except Exception:
            print(json.dumps({"status": "downloading", "model": model_name}))
            sys.stdout.flush()

        # Step 2: Load the model (this will automatically download if not cached)
        summarizer = pipeline("summarization", model=model_name, device="cpu")
        
        # Step 3: Tell PHP we are ready for data
        print(json.dumps({"status": "ready"}))
        sys.stdout.flush()

    except Exception as e:
        print(json.dumps({"error": f"Failed to load model: {str(e)}"}), file=sys.stderr)
        sys.exit(1)

    # Step 4: Listen for inputs in a loop until PHP closes the pipe
    for line in sys.stdin:
        line = line.strip()
        if not line:
            continue

        try:
            input_data = json.loads(line)
            instruction = input_data.get('instruction', 'summarize')
            text = input_data.get('text', '')

            if not text:
                print(json.dumps({"summary": ""}))
                sys.stdout.flush()
                continue

            prompt = f"{instruction}: {text}"

            result = summarizer(
                prompt, 
                max_length=150, 
                min_length=30, 
                do_sample=False, 
                truncation=True
            )

            # Output the result and flush
            print(json.dumps({"summary": result[0]['summary_text']}))
            sys.stdout.flush()

        except Exception as e:
            # Send error back via JSON so PHP doesn't hang
            print(json.dumps({"error": str(e)}))
            sys.stdout.flush()

if __name__ == "__main__":
    main()