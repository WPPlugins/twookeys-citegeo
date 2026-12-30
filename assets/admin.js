/**
 * CiteGEO — Pure Vanilla JS Admin Client
 * Handles Settings API test, Editor Cockpit (Gutenberg & Classic), Image Alt extraction,
 * 2-Column Fullscreen Modal, Pro Block Injection, Pro SEO Bridge Sync, and Bulk Queue.
 */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var config = window.citegeoData || {};
		var t = config.i18n || {};

		function createEl(tag, className, text) {
			var node = document.createElement(tag);
			if (className) {
				node.className = className;
			}
			if (typeof text === 'string') {
				node.textContent = text;
			}
			return node;
		}

		function fallbackCopy(text, onSuccess) {
			var textarea = document.createElement('textarea');
			textarea.value = text;
			textarea.setAttribute('readonly', '');
			textarea.style.position = 'fixed';
			textarea.style.left = '-9999px';
			document.body.appendChild(textarea);
			textarea.select();
			try {
				document.execCommand('copy');
				onSuccess();
			} catch (e) {
				// Clipboard blocked silently.
			}
			document.body.removeChild(textarea);
		}

		function copyToClipboard(text, btn) {
			function markCopied() {
				var orig = btn.textContent;
				btn.textContent = t.copied || 'Copied ✓';
				btn.classList.add('is-copied');
				setTimeout(function () {
					btn.textContent = orig;
					btn.classList.remove('is-copied');
				}, 1800);
			}

			if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
				navigator.clipboard.writeText(text).then(markCopied).catch(function () {
					fallbackCopy(text, markCopied);
				});
			} else {
				fallbackCopy(text, markCopied);
			}
		}

		function createCopyButton(getText, label) {
			var btn = createEl('button', 'citegeo-copy-btn', label || t.copy || 'Copy');
			btn.type = 'button';
			btn.addEventListener('click', function () {
				copyToClipboard(getText(), btn);
			});
			return btn;
		}

		function createLockedProLink(label) {
			var link = createEl('a', 'citegeo-locked-inline-btn', label);
			link.href = config.upgradeUrl || 'https://aetherpress.dev/citegeo-pro';
			link.target = '_blank';
			link.rel = 'noopener noreferrer';
			link.appendChild(createEl('span', 'citegeo-pro-badge', t.proBadge || 'PRO'));
			return link;
		}

		/* =====================================================================
		 * 1. SETTINGS PAGE: Provider Switcher, Key Toggle, Context Sync & Test
		 * ===================================================================== */
		var providerSelect = document.getElementById('citegeo_ai_provider');
		var keyInput = document.getElementById('citegeo_api_key_input');
		var keyDescEl = document.getElementById('citegeo-api-key-description');
		var toggleKeyBtn = document.getElementById('citegeo-toggle-key-btn');
		var testConnBtn = document.getElementById('citegeo-test-connection-btn');
		var testSpinner = document.getElementById('citegeo-test-spinner');
		var testResultBox = document.getElementById('citegeo-test-result');
		var modelSelect = document.getElementById('citegeo_model');
		var modelDescEl = document.getElementById('citegeo-model-description');
		var customWrap = document.getElementById('citegeo-openrouter-custom-wrap');
		var customModelInput = document.getElementById('citegeo_openrouter_custom_model');

		var providersConfig = (config.providersConfig && typeof config.providersConfig === 'object') ? config.providersConfig : {};
		var cachedModelsMap = (config.cachedModelsMap && typeof config.cachedModelsMap === 'object') ? config.cachedModelsMap : {};
		var maskedKeys = (config.maskedKeys && typeof config.maskedKeys === 'object') ? config.maskedKeys : {};

		function syncCustomModelVisibility() {
			if (!customWrap || !providerSelect || !modelSelect) {
				return;
			}
			var isCustomOpenRouter = providerSelect.value === 'openrouter' && modelSelect.value === 'custom';
			customWrap.style.display = isCustomOpenRouter ? 'block' : 'none';
		}

		function populateModelSelect(providerSlug, modelsMap, preferredModel, strictApiOnly) {
			if (!modelSelect) {
				return;
			}
			var cfg = providersConfig[providerSlug] || {};
			var list = (modelsMap && typeof modelsMap === 'object' && Object.keys(modelsMap).length > 0)
				? Object.assign({}, modelsMap)
				: (cfg.models ? Object.assign({}, cfg.models) : {});

			if (providerSlug === 'openrouter' && !list.custom) {
				list.custom = 'Custom Model ID...';
			}

			var targetModel = preferredModel || '';
			if (!strictApiOnly && targetModel && !list[targetModel] && /^[a-zA-Z0-9._:\/-]{2,140}$/.test(targetModel)) {
				var withSaved = {};
				withSaved[targetModel] = targetModel;
				Object.keys(list).forEach(function (k) {
					withSaved[k] = list[k];
				});
				list = withSaved;
			}

			modelSelect.innerHTML = '';
			var modelIds = Object.keys(list);
			modelIds.forEach(function (modelId) {
				var opt = document.createElement('option');
				opt.value = modelId;
				opt.textContent = list[modelId];
				modelSelect.appendChild(opt);
			});

			if (targetModel && Object.prototype.hasOwnProperty.call(list, targetModel)) {
				modelSelect.value = targetModel;
			} else if (cfg.default_model && Object.prototype.hasOwnProperty.call(list, cfg.default_model)) {
				modelSelect.value = cfg.default_model;
			} else if (modelIds.length > 0) {
				modelSelect.value = modelIds[0];
			}

			syncCustomModelVisibility();
		}

		function showSettingsNotice(targetBox, type, message) {
			if (!targetBox) {
				return;
			}
			targetBox.innerHTML = '';
			if (!message) {
				return;
			}
			var notice = createEl('div', type === 'success' ? 'notice notice-success inline' : 'notice notice-error inline');
			notice.style.margin = '0';
			notice.style.padding = '8px 12px';
			notice.appendChild(createEl('p', '', message));
			targetBox.appendChild(notice);
		}

		function rebuildProviderFields(providerSlug, preserveCurrentModel) {
			var cfg = providersConfig[providerSlug];
			if (!cfg) {
				return;
			}

			var activeModels = cachedModelsMap[providerSlug] || cfg.models || {};
			var previousModel = preserveCurrentModel && modelSelect ? modelSelect.value : '';
			populateModelSelect(providerSlug, activeModels, previousModel);

			if (modelDescEl && cfg.model_help) {
				modelDescEl.textContent = cfg.model_help;
			}

			if (keyInput) {
				keyInput.placeholder = cfg.placeholder || '';
				var storedMask = maskedKeys[providerSlug] || '';
				keyInput.value = storedMask;
				keyInput.type = 'password';
				if (toggleKeyBtn) {
					toggleKeyBtn.textContent = t.show || 'Show';
				}
			}

			if (keyDescEl) {
				var hasStored = !!(maskedKeys[providerSlug]);
				if (hasStored && t.storedKeyNotice) {
					keyDescEl.textContent = t.storedKeyNotice.replace('%s', cfg.short_name || providerSlug);
				} else if (cfg.key_help) {
					keyDescEl.textContent = cfg.key_help;
				}
			}

			if (testResultBox) {
				testResultBox.innerHTML = '';
			}
		}

		if (providerSelect) {
			providerSelect.addEventListener('change', function () {
				rebuildProviderFields(providerSelect.value, false);
			});
		}

		if (modelSelect) {
			modelSelect.addEventListener('change', syncCustomModelVisibility);
			syncCustomModelVisibility();
		}

		if (toggleKeyBtn && keyInput) {
			toggleKeyBtn.addEventListener('click', function () {
				var isPass = keyInput.type === 'password';
				keyInput.type = isPass ? 'text' : 'password';
				toggleKeyBtn.textContent = isPass ? (t.hide || 'Hide') : (t.show || 'Show');
			});
		}

		if (testConnBtn) {
			testConnBtn.addEventListener('click', function () {
				var provider = providerSelect ? providerSelect.value : (config.activeProvider || 'gemini');
				var apiKey = keyInput ? keyInput.value.trim() : '';
				var model = modelSelect ? modelSelect.value : 'gemini-3.5-flash-lite';
				var customModel = customModelInput ? customModelInput.value.trim() : '';

				testConnBtn.disabled = true;
				testConnBtn.textContent = t.testingFetching || 'Verifying & Fetching...';
				if (testSpinner) {
					testSpinner.classList.add('is-active');
				}
				if (testResultBox) {
					testResultBox.innerHTML = '';
				}

				var formData = new FormData();
				formData.append('action', 'citegeo_test_connection');
				formData.append('nonce', config.nonce || '');
				formData.append('provider', provider);
				formData.append('api_key', apiKey);
				formData.append('model', model);
				formData.append('custom_model', customModel);

				fetch(config.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData
				})
				.then(function (res) {
					return res.json().catch(function () {
						return { success: false, data: { message: t.serverInvalidJson || 'Invalid server response.' } };
					});
				})
				.then(function (payload) {
					if (payload && payload.data && payload.data.models && typeof payload.data.models === 'object' && Object.keys(payload.data.models).length > 0) {
						cachedModelsMap[provider] = payload.data.models;
						var chosenModel = payload.data.selected_model || payload.data.selectedModel || (modelSelect ? modelSelect.value : '');
						populateModelSelect(provider, payload.data.models, chosenModel, true);
					}
					if (payload && payload.success) {
						showSettingsNotice(testResultBox, 'success', (payload.data && payload.data.message) || 'OK');
					} else {
						showSettingsNotice(testResultBox, 'error', (payload && payload.data && payload.data.message) || 'Connection failed.');
					}
				})
				.catch(function () {
					showSettingsNotice(testResultBox, 'error', t.networkError || 'Network error.');
				})
				.finally(function () {
					testConnBtn.disabled = false;
					testConnBtn.textContent = t.testAndFetchModels || 'Verify & Fetch Models';
					if (testSpinner) {
						testSpinner.classList.remove('is-active');
					}
				});
			});
		}

		/* =====================================================================
		 * 2. SHARED REPORT CARDS & 85% 2-COLUMN MODAL BUILDER
		 * ===================================================================== */
		var activeModal = null;

		function closeModal() {
			if (activeModal && activeModal.parentNode) {
				activeModal.parentNode.removeChild(activeModal);
			}
			activeModal = null;
		}

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && activeModal) {
				closeModal();
			}
		});

		function getScoreMeta(score) {
			if (score >= 80) {
				return {
					colorClass: 'citegeo-score-green',
					statusText: t.strongAuthority || 'Strong Authority & GEO Readiness'
				};
			}
			if (score >= 50) {
				return {
					colorClass: 'citegeo-score-orange',
					statusText: t.moderateAuthority || 'Moderate Authority — Room to Grow'
				};
			}
			return {
				colorClass: 'citegeo-score-red',
				statusText: t.weakAuthority || 'Low Authority — Needs Depth'
			};
		}

		function buildReportCards(report, options) {
			var allowEditorActions = Boolean(options && options.allowEditorActions);
			var onInsertSection = options && options.onInsertSection;
			var onSyncSeo = options && options.onSyncSeo;

			// 1. Score Card
			var score = Number(report.overall_score || 0);
			var scoreMeta = getScoreMeta(score);
			var scoreCard = createEl('div', 'citegeo-card');
			scoreCard.appendChild(createEl('h4', 'citegeo-card-title', t.cardScoreTitle || '1. Overall Authority & GEO Score'));

			var scoreRow = createEl('div', 'citegeo-score-row');
			var scoreBadge = createEl('div', 'citegeo-score-badge ' + scoreMeta.colorClass);
			scoreBadge.appendChild(createEl('span', 'citegeo-score-value', String(score)));
			scoreBadge.appendChild(createEl('span', 'citegeo-score-max', '/100'));
			scoreRow.appendChild(scoreBadge);
			scoreRow.appendChild(createEl('div', 'citegeo-score-label', scoreMeta.statusText));
			scoreCard.appendChild(scoreRow);

			if (report.score_summary) {
				scoreCard.appendChild(createEl('p', 'citegeo-text', report.score_summary));
			}

			// 2. Topical Authority Map
			var topical = report.topical_authority || {};
			var topicalCard = createEl('div', 'citegeo-card');
			topicalCard.appendChild(createEl('h4', 'citegeo-card-title', t.cardTopicalTitle || '2. Topical Authority Map'));

			topicalCard.appendChild(createEl('div', 'citegeo-sublabel', t.strongConcepts || 'Strong Concepts Covered'));
			var strongWrap = createEl('div', 'citegeo-tags');
			var strongList = Array.isArray(topical.strong_concepts) ? topical.strong_concepts : [];
			if (strongList.length > 0) {
				strongList.forEach(function (concept) {
					strongWrap.appendChild(createEl('span', 'citegeo-tag citegeo-tag-strong', String(concept)));
				});
			} else {
				strongWrap.appendChild(createEl('p', 'citegeo-text', t.noStrongConcepts || 'No distinct strong concepts detected.'));
			}
			topicalCard.appendChild(strongWrap);

			topicalCard.appendChild(createEl('div', 'citegeo-sublabel', t.missingSubtopics || 'Missing Subtopics / Blind Spots'));
			var missingWrap = createEl('div', 'citegeo-tags');
			var missingList = Array.isArray(topical.missing_subtopics) ? topical.missing_subtopics : [];
			if (missingList.length > 0) {
				missingList.forEach(function (topic) {
					missingWrap.appendChild(createEl('span', 'citegeo-tag citegeo-tag-missing', String(topic)));
				});
			} else {
				missingWrap.appendChild(createEl('p', 'citegeo-text', t.noMissingSubtopics || 'No critical topical gaps detected.'));
			}
			topicalCard.appendChild(missingWrap);

			// 3. Image Alt Attribute Audit (Free Feature)
			var imgAudit = report.image_audit || {};
			var totalImgs = Number(imgAudit.total_images || 0);
			var passedImgs = Number(imgAudit.passed_count || 0);
			var issueImgs = Number(imgAudit.issue_count || 0);
			var imgIssues = Array.isArray(imgAudit.issues) ? imgAudit.issues : [];

			var imageCard = createEl('div', 'citegeo-card');
			imageCard.appendChild(createEl('h4', 'citegeo-card-title', t.cardImageAltTitle || '3. Image Alt Attribute Audit'));

			if (totalImgs === 0) {
				imageCard.appendChild(createEl('p', 'citegeo-text', t.noImagesFound || 'No images found in this post.'));
			} else {
				var metrics = createEl('div', 'citegeo-alt-metrics');
				metrics.appendChild(createEl('span', 'citegeo-alt-metric', (t.imagesSummary || 'Images checked:') + ' ' + totalImgs));
				metrics.appendChild(createEl('span', 'citegeo-alt-metric', (t.imagesPassed || 'Passed:') + ' ' + passedImgs));
				metrics.appendChild(createEl('span', 'citegeo-alt-metric', (t.imagesIssues || 'Issues:') + ' ' + issueImgs));
				imageCard.appendChild(metrics);

				if (imgIssues.length === 0) {
					imageCard.appendChild(createEl('p', 'citegeo-text', t.allImagesPassed || 'All images have descriptive, unique alt attributes.'));
				} else {
					imgIssues.forEach(function (iss) {
						var issBox = createEl('div', 'citegeo-alt-issue-item');
						var issHead = createEl('div', 'citegeo-alt-issue-head');
						issHead.appendChild(createEl('span', '', iss.src_label || 'Image'));
						issHead.appendChild(createEl('span', 'citegeo-alt-issue-type', String(iss.issue_type || 'issue').toUpperCase()));
						issBox.appendChild(issHead);
						var detailLine = iss.issue_msg || '';
						if (iss.alt_text) {
							detailLine += ' ("' + iss.alt_text + '")';
						}
						issBox.appendChild(createEl('p', 'citegeo-alt-issue-msg', detailLine));
						imageCard.appendChild(issBox);
					});
				}
			}

			// 4. GEO Readiness & Suggested Sections
			var geo = report.geo_readiness || {};
			var geoCard = createEl('div', 'citegeo-card');
			geoCard.appendChild(createEl('h4', 'citegeo-card-title', t.cardGeoTitle || '4. GEO (AI Citation) Readiness'));

			if (geo.citation_gaps) {
				geoCard.appendChild(createEl('p', 'citegeo-text', geo.citation_gaps));
			}

			var sections = Array.isArray(geo.suggested_sections) ? geo.suggested_sections : [];
			if (sections.length > 0) {
				geoCard.appendChild(createEl('div', 'citegeo-sublabel', t.suggestedGeoSections || 'Citation-Ready GEO Sections'));
				sections.forEach(function (sec) {
					var box = createEl('div', 'citegeo-suggestion-box');
					var titleWrap = createEl('div', 'citegeo-suggestion-title');
					titleWrap.appendChild(createEl('span', 'citegeo-heading-chip', sec.heading_level || 'H2'));
					titleWrap.appendChild(document.createTextNode(sec.heading_text || ''));
					box.appendChild(titleWrap);

					if (sec.summary_paragraph) {
						var pNode = createEl('p', 'citegeo-text', sec.summary_paragraph);
						pNode.style.marginTop = '6px';
						box.appendChild(pNode);
					}

					var actionsRow = createEl('div', 'citegeo-inline-actions');
					actionsRow.appendChild(createCopyButton(function () {
						return (sec.heading_text || '') + '\n\n' + (sec.summary_paragraph || '');
					}, t.copy || 'Copy'));

					if (allowEditorActions) {
						if (config.isPro && typeof onInsertSection === 'function') {
							var insertBtn = createEl('button', 'citegeo-apply-btn', t.insertBlock || 'Insert Block');
							insertBtn.type = 'button';
							insertBtn.addEventListener('click', function () {
								onInsertSection(sec, insertBtn);
							});
							actionsRow.appendChild(insertBtn);
						} else {
							actionsRow.appendChild(createLockedProLink(t.insertBlock || 'Insert Block'));
						}
					}

					box.appendChild(actionsRow);
					geoCard.appendChild(box);
				});
			}

			// 5. SEO Titles & Meta Description
			var seo = report.seo_meta || {};
			var seoCard = createEl('div', 'citegeo-card');
			seoCard.appendChild(createEl('h4', 'citegeo-card-title', t.cardSeoTitle || '5. SEO Titles & Meta Description'));

			var altTitles = Array.isArray(seo.alternative_titles) ? seo.alternative_titles : [];
			if (altTitles.length > 0) {
				seoCard.appendChild(createEl('div', 'citegeo-sublabel', t.altTitlesLabel || 'Alternative SEO Titles'));
				altTitles.forEach(function (altTitle) {
					var item = createEl('div', 'citegeo-seo-item');
					item.appendChild(createEl('div', 'citegeo-seo-value', String(altTitle)));

					var tActions = createEl('div', 'citegeo-inline-actions');
					tActions.appendChild(createCopyButton(function () {
						return String(altTitle);
					}, t.copy || 'Copy'));

					if (allowEditorActions) {
						if (config.isPro && typeof onSyncSeo === 'function') {
							var syncTitleBtn = createEl('button', 'citegeo-apply-btn', t.syncSeo || 'Sync to SEO');
							syncTitleBtn.type = 'button';
							syncTitleBtn.addEventListener('click', function () {
								onSyncSeo('title', String(altTitle), syncTitleBtn);
							});
							tActions.appendChild(syncTitleBtn);
						} else {
							tActions.appendChild(createLockedProLink(t.syncSeo || 'Sync to SEO'));
						}
					}

					item.appendChild(tActions);
					seoCard.appendChild(item);
				});
			}

			if (seo.meta_description) {
				seoCard.appendChild(createEl('div', 'citegeo-sublabel', t.metaDescLabel || 'Suggested Meta Description'));
				var metaItem = createEl('div', 'citegeo-seo-item');
				var metaTextWrap = createEl('div', 'citegeo-seo-value');
				metaTextWrap.appendChild(document.createTextNode(seo.meta_description));
				metaTextWrap.appendChild(
					createEl('span', 'citegeo-char-count', String(seo.meta_description.length) + ' ' + (t.chars || 'chars'))
				);
				metaItem.appendChild(metaTextWrap);

				var mActions = createEl('div', 'citegeo-inline-actions');
				mActions.appendChild(createCopyButton(function () {
					return seo.meta_description;
				}, t.copy || 'Copy'));

				if (allowEditorActions) {
					if (config.isPro && typeof onSyncSeo === 'function') {
						var syncDescBtn = createEl('button', 'citegeo-apply-btn', t.syncSeo || 'Sync to SEO');
						syncDescBtn.type = 'button';
						syncDescBtn.addEventListener('click', function () {
							onSyncSeo('description', seo.meta_description, syncDescBtn);
						});
						mActions.appendChild(syncDescBtn);
					} else {
						mActions.appendChild(createLockedProLink(t.syncSeo || 'Sync to SEO'));
					}
				}

				metaItem.appendChild(mActions);
				seoCard.appendChild(metaItem);
			}

			// 6. FAQPage JSON-LD Schema Card (Pro Auto-Injected / Free Locked Preview)
			var faqItems = Array.isArray(report.faq_items) ? report.faq_items : [];
			var faqCard = createEl('div', config.isPro ? 'citegeo-card' : 'citegeo-card citegeo-card-locked');
			var faqTitle = createEl('h4', 'citegeo-card-title');
			faqTitle.appendChild(createEl('span', '', t.cardFaqTitle || '6. FAQPage JSON-LD Schema'));
			if (!config.isPro) {
				faqTitle.appendChild(createEl('span', 'citegeo-pro-badge', t.proBadge || 'PRO'));
			}
			faqCard.appendChild(faqTitle);

			if (!config.isPro) {
				faqCard.appendChild(createEl('p', 'citegeo-text', t.faqProDesc || 'Pro automatically injects valid FAQPage JSON-LD structured data into <head> for AI answer engines.'));
				var upRow = createEl('div', 'citegeo-inline-actions');
				upRow.appendChild(createLockedProLink(t.upgradeToPro || 'Upgrade to Pro'));
				faqCard.appendChild(upRow);
			} else if (faqItems.length > 0) {
				faqCard.appendChild(createEl('p', 'citegeo-text', t.faqActiveDesc || 'Review these answers, then insert them into your post. Schema is output only for questions that appear in the post content:'));
				faqItems.forEach(function (faq) {
					var fBox = createEl('div', 'citegeo-suggestion-box');
					fBox.appendChild(createEl('div', 'citegeo-suggestion-title', faq.question || ''));
					var aNode = createEl('p', 'citegeo-text', faq.answer || '');
					aNode.style.marginTop = '4px';
					fBox.appendChild(aNode);
					if (allowEditorActions && typeof onInsertSection === 'function') {
						var faqInsertBtn = createEl('button', 'citegeo-apply-btn', t.insertFaq || 'Insert into post');
						faqInsertBtn.type = 'button';
						faqInsertBtn.addEventListener('click', function () {
							onInsertSection({
								heading_level: 'H3',
								heading_text: faq.question || '',
								summary_paragraph: faq.answer || ''
							}, faqInsertBtn);
						});
						fBox.appendChild(faqInsertBtn);
					}
					faqCard.appendChild(fBox);
				});
			}

			// 7. Internal Link Suggestions
			var links = Array.isArray(report.internal_links) ? report.internal_links : [];
			var linksCard = createEl('div', 'citegeo-card');
			linksCard.appendChild(createEl('h4', 'citegeo-card-title', t.cardLinksTitle || '7. Internal Link Suggestions'));

			if (links.length === 0) {
				linksCard.appendChild(createEl('p', 'citegeo-text', t.noInternalLinks || 'No strong semantic internal link matches found.'));
			} else {
				links.forEach(function (lk) {
					var lBox = createEl('div', 'citegeo-suggestion-box');
					lBox.appendChild(createEl('div', 'citegeo-suggestion-title', lk.target_title || ''));
					if (lk.target_url) {
						var urlAnchor = createEl('a', 'citegeo-link-url', lk.target_url);
						urlAnchor.href = lk.target_url;
						urlAnchor.target = '_blank';
						urlAnchor.rel = 'noopener noreferrer';
						lBox.appendChild(urlAnchor);
					}
					if (lk.anchor_context) {
						var ctxP = createEl('p', 'citegeo-text', lk.anchor_context);
						ctxP.style.marginTop = '5px';
						lBox.appendChild(ctxP);
					}
					var lActions = createEl('div', 'citegeo-inline-actions');
					lActions.appendChild(createCopyButton(function () {
						return lk.html_link || ('<a href="' + (lk.target_url || '') + '">' + (lk.target_title || '') + '</a>');
					}, t.copyLink || 'Copy Link'));
					lBox.appendChild(lActions);
					linksCard.appendChild(lBox);
				});
			}

			// 8. Editorial Style & Readability
			var style = report.editorial_style || {};
			var styleCard = createEl('div', 'citegeo-card');
			styleCard.appendChild(createEl('h4', 'citegeo-card-title', t.cardStyleTitle || '8. Editorial Style & Readability'));

			if (style.tone_fit) {
				var toneBlock = createEl('div', 'citegeo-style-block');
				toneBlock.appendChild(createEl('div', 'citegeo-sublabel', t.toneFitLabel || 'Brand Voice Alignment'));
				toneBlock.appendChild(createEl('p', 'citegeo-text', style.tone_fit));
				styleCard.appendChild(toneBlock);
			}

			if (style.readability_notes) {
				var readBlock = createEl('div', 'citegeo-style-block');
				readBlock.appendChild(createEl('div', 'citegeo-sublabel', t.readabilityLabel || 'Structure & Readability'));
				readBlock.appendChild(createEl('p', 'citegeo-text', style.readability_notes));
				styleCard.appendChild(readBlock);
			}

			return {
				scoreCard: scoreCard,
				topicalCard: topicalCard,
				imageCard: imageCard,
				geoCard: geoCard,
				seoCard: seoCard,
				faqCard: faqCard,
				linksCard: linksCard,
				styleCard: styleCard
			};
		}

		function openFullscreenModal(report, titleText, cardOptions) {
			if (!report || typeof report !== 'object') {
				return;
			}
			closeModal();

			var overlay = createEl('div', 'citegeo-modal-overlay');
			overlay.addEventListener('click', function (e) {
				if (e.target === overlay) {
					closeModal();
				}
			});

			var dialog = createEl('div', 'citegeo-modal-dialog');
			dialog.setAttribute('role', 'dialog');
			dialog.setAttribute('aria-modal', 'true');

			var header = createEl('div', 'citegeo-modal-header');
			var titleWrap = createEl('div', 'citegeo-modal-heading-wrap');
			titleWrap.appendChild(createEl('h2', 'citegeo-modal-title', titleText || t.modalDefaultTitle || 'CiteGEO Authority & GEO Report'));
			if (report.meta && report.meta.analyzed_at_formatted) {
				titleWrap.appendChild(
					createEl(
						'span',
						'citegeo-modal-subtitle',
						(t.lastAnalyzed || 'Last analyzed:') + ' ' + report.meta.analyzed_at_formatted + ' • ' + (report.meta.model_used || '')
					)
				);
			}
			header.appendChild(titleWrap);

			var closeBtn = createEl('button', 'citegeo-modal-close', t.close || 'Close ✕');
			closeBtn.type = 'button';
			closeBtn.addEventListener('click', closeModal);
			header.appendChild(closeBtn);
			dialog.appendChild(header);

			var bodyGrid = createEl('div', 'citegeo-modal-body');
			var leftCol = createEl('div', 'citegeo-modal-col');
			var rightCol = createEl('div', 'citegeo-modal-col');

			var cards = buildReportCards(report, cardOptions || {});
			leftCol.appendChild(cards.scoreCard);
			leftCol.appendChild(cards.topicalCard);
			leftCol.appendChild(cards.imageCard);
			leftCol.appendChild(cards.styleCard);

			rightCol.appendChild(cards.geoCard);
			rightCol.appendChild(cards.seoCard);
			rightCol.appendChild(cards.faqCard);
			rightCol.appendChild(cards.linksCard);

			bodyGrid.appendChild(leftCol);
			bodyGrid.appendChild(rightCol);
			dialog.appendChild(bodyGrid);
			overlay.appendChild(dialog);
			document.body.appendChild(overlay);
			activeModal = overlay;
		}

		/* =====================================================================
		 * 3. POST / PAGE EDITOR COCKPIT
		 * ===================================================================== */
		var cockpitRoot = document.getElementById('citegeo-cockpit-root');
		if (cockpitRoot) {
			var analyzeBtn = document.getElementById('citegeo-analyze-btn');
			var modalOpenBtn = document.getElementById('citegeo-open-modal-btn');
			var loadingEl = document.getElementById('citegeo-loading');
			var errorEl = document.getElementById('citegeo-error');
			var feedbackEl = document.getElementById('citegeo-feedback');
			var reportContainer = document.getElementById('citegeo-report-container');

			var currentReport = (config.savedReport && typeof config.savedReport === 'object')
				? config.savedReport
				: null;

			function setEditorError(message) {
				if (!errorEl) {
					return;
				}
				errorEl.innerHTML = '';
				if (!message) {
					errorEl.hidden = true;
					return;
				}
				errorEl.appendChild(createEl('p', '', message));
				errorEl.hidden = false;
			}

			function setEditorFeedback(message) {
				if (!feedbackEl) {
					return;
				}
				feedbackEl.innerHTML = '';
				if (!message) {
					feedbackEl.hidden = true;
					return;
				}
				feedbackEl.appendChild(createEl('p', '', message));
				feedbackEl.hidden = false;
				setTimeout(function () {
					if (feedbackEl) {
						feedbackEl.hidden = true;
					}
				}, 3500);
			}

			function isGutenbergActive() {
				return Boolean(
					typeof window.wp !== 'undefined' &&
					window.wp &&
					window.wp.data &&
					typeof window.wp.data.select === 'function' &&
					window.wp.data.select('core/editor')
				);
			}

			function getCurrentPostId() {
				var postId = Number(config.postId || 0);
				if (isGutenbergActive()) {
					var edSelect = window.wp.data.select('core/editor');
					if (edSelect && typeof edSelect.getCurrentPostId === 'function') {
						var gId = Number(edSelect.getCurrentPostId() || 0);
						if (gId > 0) {
							return gId;
						}
					}
				}
				var postIdInput = document.getElementById('post_ID');
				if (!postId && postIdInput && postIdInput.value) {
					postId = Number(postIdInput.value);
				}
				return postId;
			}

			function parseHtmlForAnalysis(html) {
				var headings = [];
				var images = [];
				var plainText = '';

				if (!html || typeof html !== 'string') {
					return { headings: headings, images: images, plainText: plainText };
				}

				var parser = new DOMParser();
				var doc = parser.parseFromString(html, 'text/html');
				var body = doc.body;
				if (!body) {
					return { headings: headings, images: images, plainText: plainText };
				}

				var unwanted = body.querySelectorAll('script, style');
				for (var u = 0; u < unwanted.length; u++) {
					if (unwanted[u].parentNode) {
						unwanted[u].parentNode.removeChild(unwanted[u]);
					}
				}

				var headingNodes = body.querySelectorAll('h2, h3');
				for (var i = 0; i < headingNodes.length; i++) {
					var hText = (headingNodes[i].textContent || '').replace(/\s+/g, ' ').trim();
					if (hText) {
						headings.push({
							level: headingNodes[i].tagName.toUpperCase(),
							text: hText
						});
					}
				}

				var imgNodes = body.querySelectorAll('img');
				for (var m = 0; m < imgNodes.length; m++) {
					images.push({
						src: imgNodes[m].getAttribute('src') || '',
						alt: imgNodes[m].getAttribute('alt') || '',
						has_alt: imgNodes[m].hasAttribute('alt')
					});
				}

				var blocks = body.querySelectorAll('h1, h2, h3, h4, h5, h6, p, li, blockquote');
				if (blocks.length > 0) {
					var lines = [];
					for (var b = 0; b < blocks.length; b++) {
						var bText = (blocks[b].textContent || '').replace(/\s+/g, ' ').trim();
						if (bText) {
							lines.push(bText);
						}
					}
					plainText = lines.join('\n\n');
				} else {
					plainText = (body.textContent || '').replace(/\s+/g, ' ').trim();
				}

				return {
					headings: headings,
					images: images,
					plainText: plainText
				};
			}

			function collectGutenbergData(blocks, headingsCollector, imagesCollector) {
				if (!Array.isArray(blocks)) {
					return;
				}
				for (var i = 0; i < blocks.length; i++) {
					var block = blocks[i];
					if (block && block.name === 'core/heading' && block.attributes) {
						var lvl = Number(block.attributes.level || 2);
						if (lvl === 2 || lvl === 3) {
							var hDoc = new DOMParser().parseFromString(String(block.attributes.content || ''), 'text/html');
							var text = ((hDoc.body && hDoc.body.textContent) || '').replace(/\s+/g, ' ').trim();
							if (text) {
								headingsCollector.push({ level: 'H' + lvl, text: text });
							}
						}
					}
					if (block && block.name === 'core/image' && block.attributes) {
						var hasAltAttr = typeof block.attributes.alt === 'string';
						imagesCollector.push({
							src: String(block.attributes.url || ''),
							alt: hasAltAttr ? block.attributes.alt : '',
							has_alt: hasAltAttr
						});
					}
					if (block && Array.isArray(block.innerBlocks) && block.innerBlocks.length > 0) {
						collectGutenbergData(block.innerBlocks, headingsCollector, imagesCollector);
					}
				}
			}

			function readFocusKeyword() {
				// 1. Rank Math Tagify
				var tagifyTexts = document.querySelectorAll('.rank-math-focus-keyword .tagify__tag-text');
				if (tagifyTexts && tagifyTexts.length > 0) {
					var kwList = [];
					for (var i = 0; i < tagifyTexts.length; i++) {
						var txt = (tagifyTexts[i].textContent || '').trim();
						if (txt) {
							kwList.push(txt);
						}
					}
					if (kwList.length > 0) {
						return kwList.join(', ');
					}
				}

				// 2. Rank Math / Yoast / AIOSEO inputs
				var selectors = [
					'#rank_math_focus_keyword',
					'input[name="rank_math_focus_keyword"]',
					'#yoast_wpseo_focuskw',
					'input[name="yoast_wpseo_focuskw"]',
					'#focus-keyword-input-metabox',
					'#aioseo-focus-keyphrase-input'
				];
				for (var s = 0; s < selectors.length; s++) {
					var el = document.querySelector(selectors[s]);
					if (el && typeof el.value === 'string' && el.value.trim() !== '') {
						return el.value.trim();
					}
				}

				return typeof config.focusKeyword === 'string' ? config.focusKeyword.trim() : '';
			}

			function readSelectedCategoryIds() {
				if (isGutenbergActive()) {
					var edSel = window.wp.data.select('core/editor');
					if (edSel && typeof edSel.getEditedPostAttribute === 'function') {
						var gCats = edSel.getEditedPostAttribute('categories');
						if (Array.isArray(gCats)) {
							return gCats
								.map(function (id) { return Number(id); })
								.filter(function (id) { return id > 0; });
						}
					}
				}

				var checkedBoxes = document.querySelectorAll('#categorychecklist input[type="checkbox"]:checked');
				if (checkedBoxes && checkedBoxes.length > 0) {
					var ids = [];
					for (var c = 0; c < checkedBoxes.length; c++) {
						var val = Number(checkedBoxes[c].value || 0);
						if (val > 0) {
							ids.push(val);
						}
					}
					return ids;
				}

				return [];
			}

			var categoryTipEl = document.getElementById('citegeo-category-tip');
			var defaultCategoryId = Number(config.defaultCategoryId || 1);

			function syncUncategorizedTip() {
				if (!categoryTipEl) {
					return;
				}
				var catIds = readSelectedCategoryIds();
				var hasSpecificCategory = catIds.some(function (id) {
					return id > 0 && id !== defaultCategoryId;
				});
				categoryTipEl.hidden = hasSpecificCategory;
			}

			if (categoryTipEl) {
				if (isGutenbergActive() && window.wp.data && typeof window.wp.data.subscribe === 'function') {
					var lastCatsKey = '';
					window.wp.data.subscribe(function () {
						var currentIds = readSelectedCategoryIds();
						var key = currentIds.join(',');
						if (key !== lastCatsKey) {
							lastCatsKey = key;
							syncUncategorizedTip();
						}
					});
				} else {
					var classicCatList = document.getElementById('categorychecklist');
					if (classicCatList) {
						classicCatList.addEventListener('change', syncUncategorizedTip);
					}
				}
			}

			function extractEditorData() {
				var postId = getCurrentPostId();
				var title = '';
				var htmlContent = '';
				var blockHeadings = [];
				var blockImages = [];

				if (isGutenbergActive()) {
					var editorSelect = window.wp.data.select('core/editor');
					title = editorSelect.getEditedPostAttribute
						? String(editorSelect.getEditedPostAttribute('title') || '')
						: '';
					htmlContent = editorSelect.getEditedPostContent
						? String(editorSelect.getEditedPostContent() || '')
						: '';

					var blockSelect = window.wp.data.select('core/block-editor');
					if (blockSelect && typeof blockSelect.getBlocks === 'function') {
						collectGutenbergData(blockSelect.getBlocks(), blockHeadings, blockImages);
					}
				} else {
					var titleInput = document.getElementById('title');
					if (titleInput && typeof titleInput.value === 'string') {
						title = titleInput.value;
					}
					var tmce = (typeof window.tinymce !== 'undefined' && window.tinymce)
						? window.tinymce.get('content')
						: null;
					if (tmce && !tmce.isHidden()) {
						htmlContent = tmce.getContent() || '';
					} else {
						var contentTextarea = document.getElementById('content');
						if (contentTextarea && typeof contentTextarea.value === 'string') {
							htmlContent = contentTextarea.value;
						}
					}
				}

				var parsed = parseHtmlForAnalysis(htmlContent);
				return {
					postId: postId,
					title: title.trim(),
					headings: blockHeadings.length > 0 ? blockHeadings : parsed.headings,
					images: blockImages.length > 0 ? blockImages : parsed.images,
					content: parsed.plainText,
					focusKeyword: readFocusKeyword(),
					categoryIds: readSelectedCategoryIds()
				};
			}

			// Pro Feature 2: 1-Click GEO Block Injection
			function insertGeoSectionToPost(sec, btn) {
				if (!config.isPro) {
					return;
				}
				var levelStr = String(sec.heading_level || 'H2').toUpperCase();
				var levelNum = levelStr === 'H3' ? 3 : 2;
				var headingText = String(sec.heading_text || '').trim();
				var paragraphText = String(sec.summary_paragraph || '').trim();

				if (!headingText && !paragraphText) {
					return;
				}

				var inserted = false;

				if (
					isGutenbergActive() &&
					window.wp.blocks &&
					typeof window.wp.blocks.createBlock === 'function' &&
					window.wp.data &&
					typeof window.wp.data.dispatch === 'function'
				) {
					try {
						var blockDispatch = window.wp.data.dispatch('core/block-editor');
						var blockSelect = window.wp.data.select('core/block-editor');
						if (blockDispatch && typeof blockDispatch.insertBlocks === 'function') {
							var blocksToInsert = [];
							if (headingText) {
								blocksToInsert.push(
									window.wp.blocks.createBlock('core/heading', {
										level: levelNum,
										content: headingText
									})
								);
							}
							if (paragraphText) {
								blocksToInsert.push(
									window.wp.blocks.createBlock('core/paragraph', {
										content: paragraphText
									})
								);
							}
							var idx = (blockSelect && typeof blockSelect.getBlockCount === 'function')
								? blockSelect.getBlockCount()
								: undefined;
							blockDispatch.insertBlocks(blocksToInsert, idx);
							inserted = true;
						}
					} catch (err) {
						setEditorError(err && err.message ? err.message : (t.blockInsertFailMsg || 'Insert failed.'));
						return;
					}
				}

				if (!inserted) {
					var tag = levelNum === 3 ? 'h3' : 'h2';
					var safeDiv = document.createElement('div');
					if (headingText) {
						var hEl = document.createElement(tag);
						hEl.textContent = headingText;
						safeDiv.appendChild(hEl);
					}
					if (paragraphText) {
						var pEl = document.createElement('p');
						pEl.textContent = paragraphText;
						safeDiv.appendChild(pEl);
					}
					var htmlToAppend = safeDiv.innerHTML;

					var tmce = (typeof window.tinymce !== 'undefined' && window.tinymce)
						? window.tinymce.get('content')
						: null;

					if (tmce && !tmce.isHidden()) {
						var existing = tmce.getContent() || '';
						tmce.setContent(existing + (existing ? '\n' : '') + htmlToAppend);
						tmce.fire('change');
						inserted = true;
					} else {
						var textarea = document.getElementById('content');
						if (textarea) {
							var cur = textarea.value || '';
							textarea.value = cur + (cur ? '\n\n' : '') + htmlToAppend;
							textarea.dispatchEvent(new Event('input', { bubbles: true }));
							textarea.dispatchEvent(new Event('change', { bubbles: true }));
							inserted = true;
						}
					}
				}

				if (inserted) {
					var orig = btn.textContent;
					btn.textContent = t.inserted || 'Inserted ✓';
					btn.classList.add('is-applied');
					setEditorFeedback(t.blockInsertedMsg || 'GEO section appended to your post content.');
					setTimeout(function () {
						btn.textContent = orig;
						btn.classList.remove('is-applied');
					}, 2000);
				} else {
					setEditorError(t.blockInsertFailMsg || 'Could not insert block automatically.');
				}
			}

			// Pro Feature 3: Sync SEO DOM stores if open
			function syncSeoPluginDom(field, value) {
				var selectors = field === 'title'
					? [
						'#rank_math_title', 'input[name="rank_math_title"]', '#rank-math-editor-title',
						'#yoast_wpseo_title', 'input[name="yoast_wpseo_title"]',
						'input[name="aioseo-post-settings[title]"]'
					]
					: [
						'#rank_math_description', 'textarea[name="rank_math_description"]', '#rank-math-editor-description',
						'#yoast_wpseo_metadesc', 'textarea[name="yoast_wpseo_metadesc"]',
						'textarea[name="aioseo-post-settings[description]"]'
					];

				for (var i = 0; i < selectors.length; i++) {
					var el = document.querySelector(selectors[i]);
					if (el) {
						el.value = value;
						el.dispatchEvent(new Event('input', { bubbles: true }));
						el.dispatchEvent(new Event('change', { bubbles: true }));
					}
				}

				try {
					if (window.wp && window.wp.data && typeof window.wp.data.dispatch === 'function') {
						var rmDispatch = window.wp.data.dispatch('rank-math');
						if (rmDispatch) {
							if (field === 'title' && typeof rmDispatch.updateSerpTitle === 'function') {
								rmDispatch.updateSerpTitle(value);
							} else if (field === 'description' && typeof rmDispatch.updateSerpDescription === 'function') {
								rmDispatch.updateSerpDescription(value);
							}
						}
					}
				} catch (e) {
					// Store not present; server meta update succeeded.
				}
			}

			function syncToSeoBridge(field, value, btn) {
				if (!config.isPro) {
					return;
				}
				var postId = getCurrentPostId();
				if (!postId || postId <= 0) {
					setEditorError(t.saveDraftFirst || 'Please save the post as a draft first.');
					return;
				}

				setEditorError('');
				var origText = btn.textContent;
				btn.disabled = true;
				btn.textContent = t.syncing || 'Syncing...';

				var formData = new FormData();
				formData.append('action', 'citegeo_sync_seo_bridge');
				formData.append('nonce', config.nonce || '');
				formData.append('post_id', String(postId));
				formData.append('field', field);
				formData.append('value', value);

				fetch(config.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData
				})
				.then(function (res) {
					return res.json().catch(function () {
						return { success: false, data: { message: t.serverInvalidJson || 'Invalid response.' } };
					});
				})
				.then(function (payload) {
					if (payload && payload.success) {
						syncSeoPluginDom(field, value);
						btn.textContent = t.synced || 'Synced ✓';
						btn.classList.add('is-applied');
						setEditorFeedback((payload.data && payload.data.message) || 'Synced.');
						setTimeout(function () {
							btn.textContent = origText;
							btn.classList.remove('is-applied');
							btn.disabled = false;
						}, 2000);
					} else {
						setEditorError((payload && payload.data && payload.data.message) || 'Sync failed.');
						btn.textContent = origText;
						btn.disabled = false;
					}
				})
				.catch(function () {
					setEditorError(t.networkError || 'Network error.');
					btn.textContent = origText;
					btn.disabled = false;
				});
			}

			function setEditorLoading(isLoading) {
				if (loadingEl) {
					loadingEl.hidden = !isLoading;
				}
				if (analyzeBtn) {
					analyzeBtn.disabled = isLoading || !config.hasApiKey;
					var lbl = analyzeBtn.querySelector('.citegeo-btn-label');
					if (lbl) {
						lbl.textContent = isLoading ? (t.analyzing || 'Analyzing...') : (t.analyzePost || 'Analyze Post');
					}
				}
			}

			function renderSidebarReport(report) {
				if (!reportContainer || !report || typeof report !== 'object') {
					return;
				}
				currentReport = report;
				if (modalOpenBtn) {
					modalOpenBtn.disabled = false;
				}

				reportContainer.innerHTML = '';

				if (report.meta) {
					var metaBar = createEl('div', 'citegeo-meta-bar');
					var dateText = report.meta.analyzed_at_formatted
						? (t.lastAnalyzed || 'Last analyzed:') + ' ' + report.meta.analyzed_at_formatted
						: '';
					metaBar.appendChild(createEl('span', '', dateText));
					metaBar.appendChild(createEl('span', '', report.meta.model_used || ''));
					reportContainer.appendChild(metaBar);
				}

				var cards = buildReportCards(report, {
					allowEditorActions: true,
					onInsertSection: insertGeoSectionToPost,
					onSyncSeo: syncToSeoBridge
				});

				reportContainer.appendChild(cards.scoreCard);
				reportContainer.appendChild(cards.topicalCard);
				reportContainer.appendChild(cards.imageCard);
				reportContainer.appendChild(cards.geoCard);
				reportContainer.appendChild(cards.seoCard);
				reportContainer.appendChild(cards.faqCard);
				reportContainer.appendChild(cards.linksCard);
				reportContainer.appendChild(cards.styleCard);
			}

			if (currentReport) {
				renderSidebarReport(currentReport);
			}

			if (modalOpenBtn) {
				modalOpenBtn.addEventListener('click', function () {
					if (!currentReport) {
						return;
					}
					var data = extractEditorData();
					openFullscreenModal(currentReport, data.title, {
						allowEditorActions: true,
						onInsertSection: insertGeoSectionToPost,
						onSyncSeo: syncToSeoBridge
					});
				});
			}

			if (analyzeBtn) {
				analyzeBtn.addEventListener('click', function () {
					setEditorError('');
					var data = extractEditorData();

					if (!data.title && (!data.content || data.content.length < 40)) {
						setEditorError(t.emptyDraftError || 'Please enter at least a title or 40+ characters of content.');
						return;
					}

					setEditorLoading(true);

					var formData = new FormData();
					formData.append('action', 'citegeo_analyze_post');
					formData.append('nonce', config.nonce || '');
					formData.append('post_id', String(data.postId || 0));
					formData.append('title', data.title);
					formData.append('headings', JSON.stringify(data.headings));
					formData.append('images', JSON.stringify(data.images));
					formData.append('content', data.content);
					formData.append('focus_keyword', data.focusKeyword);
					formData.append('category_ids', JSON.stringify(data.categoryIds || []));

					fetch(config.ajaxUrl, {
						method: 'POST',
						credentials: 'same-origin',
						body: formData
					})
					.then(function (res) {
						return res.json().catch(function () {
							return { success: false, data: { message: t.serverInvalidJson || 'Invalid JSON response.' } };
						});
					})
					.then(function (payload) {
						if (payload && payload.success && payload.data) {
							renderSidebarReport(payload.data);
							setEditorFeedback(t.analysisSaved || 'Analysis completed and saved.');
						} else {
							setEditorError((payload && payload.data && payload.data.message) || 'Analysis failed.');
						}
					})
					.catch(function () {
						setEditorError(t.networkError || 'Network error.');
					})
					.finally(function () {
						setEditorLoading(false);
					});
				});
			}
		}

		/* =====================================================================
		 * 4. ALL-POSTS AUTHORITY COCKPIT DASHBOARD & PRO RESUMABLE BULK QUEUE
		 * ===================================================================== */
		var dashRoot = document.getElementById('citegeo-dashboard-root');
		if (dashRoot) {
			var reportsMap = (config.reportsMap && typeof config.reportsMap === 'object') ? config.reportsMap : {};
			var queuePostTitles = (config.queuePostTitles && typeof config.queuePostTitles === 'object') ? config.queuePostTitles : {};
			var selectAll = document.getElementById('citegeo-select-all');
			var bulkBtn = document.getElementById('citegeo-bulk-analyze-btn');
			var stopBtn = document.getElementById('citegeo-bulk-stop-btn');
			var queueBox = document.getElementById('citegeo-queue-box');
			var queueStatus = document.getElementById('citegeo-queue-status');
			var queueCurrent = document.getElementById('citegeo-queue-current');
			var queueFill = document.getElementById('citegeo-queue-fill');
			var dashNotice = document.getElementById('citegeo-dash-notice');
			var resumeBanner = document.getElementById('citegeo-resume-queue-banner');
			var resumeText = document.getElementById('citegeo-resume-queue-text');
			var resumeMeta = document.getElementById('citegeo-resume-queue-meta');
			var resumeBtn = document.getElementById('citegeo-resume-queue-btn');
			var discardBtn = document.getElementById('citegeo-discard-queue-btn');

			var queueRunning = false;
			var stopRequested = false;
			var activeBackoffTimer = null;

			function showDashNotice(msg) {
				if (!dashNotice) {
					return;
				}
				dashNotice.innerHTML = '';
				if (!msg) {
					dashNotice.hidden = true;
					return;
				}
				dashNotice.appendChild(createEl('p', '', msg));
				dashNotice.hidden = false;
			}

			function getPostTitleForQueue(postId) {
				var idStr = String(postId);
				var row = document.getElementById('citegeo-row-' + idStr);
				if (row && row.getAttribute('data-post-title')) {
					return row.getAttribute('data-post-title');
				}
				if (queuePostTitles[idStr]) {
					return queuePostTitles[idStr];
				}
				return '#' + idStr;
			}

			function updateResumeBannerUI(queueState) {
				if (!resumeBanner) {
					return;
				}
				if (!queueState || !Array.isArray(queueState.remaining) || queueState.remaining.length === 0) {
					resumeBanner.hidden = true;
					return;
				}
				var remCount = queueState.remaining.length;
				var totalCount = Math.max(remCount, Number(queueState.total || remCount));
				var doneCount = Math.max(0, totalCount - remCount);

				if (resumeText) {
					var tpl = remCount === 1
						? (t.incompleteQueueSingle || 'Incomplete bulk queue found (%d post remaining).')
						: (t.incompleteQueuePlural || 'Incomplete bulk queue found (%d posts remaining).');
					resumeText.textContent = tpl.replace('%d', String(remCount));
				}
				if (resumeMeta) {
					resumeMeta.textContent = (t.incompleteQueueMeta || '(%1$d of %2$d completed)')
						.replace('%1$d', String(doneCount))
						.replace('%2$d', String(totalCount));
				}
				if (resumeBtn) {
					resumeBtn.disabled = !config.hasApiKey;
				}
				if (discardBtn) {
					discardBtn.disabled = false;
					discardBtn.textContent = t.discardQueue || 'Discard';
				}
				resumeBanner.hidden = false;
			}

			function updateDashRowUI(postId, report) {
				reportsMap[postId] = report;
				var row = document.getElementById('citegeo-row-' + postId);
				if (!row) {
					return;
				}

				var scoreCell = row.querySelector('.citegeo-col-score');
				var altCell = row.querySelector('.citegeo-col-alt');
				var dateCell = row.querySelector('.citegeo-col-date');
				var viewBtn = row.querySelector('.citegeo-row-view-btn');

				var score = Number(report.overall_score || 0);
				var cls = score >= 80 ? 'citegeo-badge-green' : (score >= 50 ? 'citegeo-badge-orange' : 'citegeo-badge-red');

				if (scoreCell) {
					scoreCell.innerHTML = '';
					scoreCell.appendChild(createEl('span', 'citegeo-dash-badge ' + cls, score + ' / 100'));
				}

				if (altCell && report.image_audit) {
					var tot = Number(report.image_audit.total_images || 0);
					var iss = Number(report.image_audit.issue_count || 0);
					var altCls = 'citegeo-badge-none';
					var altTxt = t.noImagesBadge || 'No Images';
					if (tot > 0) {
						if (iss > 0) {
							altCls = 'citegeo-badge-red';
							altTxt = iss + ' ' + (t.issuesBadgeSuffix || 'Issues');
						} else {
							altCls = 'citegeo-badge-green';
							altTxt = t.allValidBadge || 'All Valid';
						}
					}
					altCell.innerHTML = '';
					altCell.appendChild(createEl('span', 'citegeo-dash-badge ' + altCls, altTxt));
				}

				if (dateCell && report.meta && report.meta.analyzed_at_formatted) {
					dateCell.textContent = report.meta.analyzed_at_formatted;
				}
				if (viewBtn) {
					viewBtn.disabled = false;
				}
			}

			function runBulkPostAnalyze(postId, isQueue) {
				var formData = new FormData();
				formData.append('action', 'citegeo_bulk_analyze_post');
				formData.append('nonce', config.nonce || '');
				formData.append('post_id', String(postId));
				formData.append('is_bulk_queue', isQueue ? '1' : '0');

				return fetch(config.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData
				}).then(function (res) {
					return res.json().catch(function () {
						return { success: false, data: { message: t.serverInvalidJson || 'Invalid server response.' } };
					}).then(function (payload) {
						return {
							httpStatus: res.status,
							payload: payload
						};
					});
				});
			}

			function manageBulkQueue(op, extraData) {
				var formData = new FormData();
				formData.append('action', 'citegeo_manage_bulk_queue');
				formData.append('nonce', config.nonce || '');
				formData.append('op', op);

				if (extraData && Array.isArray(extraData.postIds)) {
					formData.append('post_ids', JSON.stringify(extraData.postIds));
				}
				if (extraData && extraData.postId) {
					formData.append('post_id', String(extraData.postId));
				}

				return fetch(config.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData
				}).then(function (res) {
					return res.json().catch(function () {
						return { success: false, data: { message: t.serverInvalidJson || 'Invalid server response.' } };
					});
				});
			}

			function isRateLimitError(httpStatus, payload) {
				if (Number(httpStatus) === 429) {
					return true;
				}
				var msg = (payload && payload.data && payload.data.message) ? String(payload.data.message).toLowerCase() : '';
				return msg.indexOf('429') !== -1 || msg.indexOf('rate limit') !== -1 || msg.indexOf('too many requests') !== -1;
			}

			function startBulkQueueRunner(idsToRun, totalCount, initialCompleted) {
				if (!Array.isArray(idsToRun) || idsToRun.length === 0) {
					return;
				}

				var ids = idsToRun.map(function (id) { return String(id); });
				var remainingIds = ids.slice();
				var total = Math.max(ids.length, Number(totalCount || ids.length));
				var completed = Math.max(0, Number(initialCompleted || 0));

				showDashNotice('');
				queueRunning = true;
				stopRequested = false;

				if (bulkBtn) {
					bulkBtn.disabled = true;
				}
				if (resumeBanner) {
					resumeBanner.hidden = true;
				}
				if (stopBtn) {
					stopBtn.hidden = false;
					stopBtn.disabled = false;
				}
				if (queueBox) {
					queueBox.hidden = false;
					queueBox.classList.remove('is-rate-limited');
				}
				if (queueStatus) {
					queueStatus.textContent = completed + ' / ' + total + ' ' + (t.analyzedProgress || 'analyzed...');
				}
				if (queueFill) {
					queueFill.style.width = Math.min(100, Math.round((completed / total) * 100)) + '%';
				}

				function finishQueue(wasStopped) {
					if (activeBackoffTimer) {
						clearInterval(activeBackoffTimer);
						activeBackoffTimer = null;
					}
					queueRunning = false;
					if (bulkBtn) {
						bulkBtn.disabled = !config.hasApiKey;
					}
					if (stopBtn) {
						stopBtn.hidden = true;
					}
					if (queueBox) {
						queueBox.classList.remove('is-rate-limited');
					}
					if (queueCurrent) {
						queueCurrent.textContent = wasStopped
							? (t.queueStopped || 'Queue stopped by user.')
							: (t.queueCompleted || 'Queue completed!');
					}
					if (wasStopped && remainingIds.length > 0) {
						config.activeBulkQueue = {
							total: total,
							remaining: remainingIds.slice()
						};
						updateResumeBannerUI(config.activeBulkQueue);
					} else {
						config.activeBulkQueue = null;
						updateResumeBannerUI(null);
					}
				}

				function advanceAfterItem(currentId, nextIndex) {
					remainingIds = remainingIds.filter(function (id) { return id !== currentId; });
					completed++;
					var row = document.getElementById('citegeo-row-' + currentId);
					var rowBtn = row ? row.querySelector('.citegeo-row-analyze-btn') : null;
					if (rowBtn) {
						rowBtn.disabled = !config.hasApiKey;
						rowBtn.textContent = t.analyzeNow || 'Analyze Now';
					}
					if (queueStatus) {
						queueStatus.textContent = completed + ' / ' + total + ' ' + (t.analyzedProgress || 'analyzed...');
					}
					if (queueFill) {
						queueFill.style.width = Math.min(100, Math.round((completed / total) * 100)) + '%';
					}
					processNext(nextIndex, 0);
				}

				function processNext(index, attempt) {
					if (stopRequested || index >= ids.length) {
						finishQueue(stopRequested);
						return;
					}

					var currentId = ids[index];
					var title = getPostTitleForQueue(currentId);
					var row = document.getElementById('citegeo-row-' + currentId);
					var rowBtn = row ? row.querySelector('.citegeo-row-analyze-btn') : null;

					if (queueBox) {
						queueBox.classList.remove('is-rate-limited');
					}
					if (queueStatus) {
						queueStatus.textContent = completed + ' / ' + total + ' ' + (t.analyzedProgress || 'analyzed...');
					}
					if (queueCurrent) {
						if (attempt > 0) {
							queueCurrent.textContent = (t.retryingAttempt || 'Retrying (%1$d/%2$d):')
								.replace('%1$d', String(attempt))
								.replace('%2$d', '3') + ' ' + title;
						} else {
							queueCurrent.textContent = (t.processingNow || 'Processing:') + ' ' + title;
						}
					}
					if (rowBtn) {
						rowBtn.disabled = true;
						rowBtn.textContent = t.queued || 'Queued...';
					}

					runBulkPostAnalyze(currentId, true)
						.then(function (resObj) {
							var httpStatus = resObj ? resObj.httpStatus : 0;
							var payload = resObj ? resObj.payload : null;

							if (payload && payload.success && payload.data) {
								updateDashRowUI(currentId, payload.data);
								advanceAfterItem(currentId, index + 1);
								return;
							}

							if (isRateLimitError(httpStatus, payload)) {
								if (stopRequested) {
									if (rowBtn) {
										rowBtn.disabled = !config.hasApiKey;
										rowBtn.textContent = t.analyzeNow || 'Analyze Now';
									}
									finishQueue(true);
									return;
								}

								if (attempt < 3) {
									var secondsLeft = 15;
									if (queueBox) {
										queueBox.classList.add('is-rate-limited');
									}
									var renderCountdown = function (sec) {
										if (queueCurrent) {
											queueCurrent.textContent = (t.rateLimitCountdown || 'API rate limit reached. Waiting %d seconds before automatically retrying...')
												.replace('%d', String(sec));
										}
									};
									renderCountdown(secondsLeft);

									activeBackoffTimer = setInterval(function () {
										if (stopRequested) {
											clearInterval(activeBackoffTimer);
											activeBackoffTimer = null;
											if (rowBtn) {
												rowBtn.disabled = !config.hasApiKey;
												rowBtn.textContent = t.analyzeNow || 'Analyze Now';
											}
											finishQueue(true);
											return;
										}
										secondsLeft--;
										if (secondsLeft <= 0) {
											clearInterval(activeBackoffTimer);
											activeBackoffTimer = null;
											processNext(index, attempt + 1);
										} else {
											renderCountdown(secondsLeft);
										}
									}, 1000);
									return;
								}

								showDashNotice('"' + title + '": ' + (t.skippedAfterRetries || 'Skipped after 3 rate-limit retries.') + ((payload && payload.data && payload.data.message) ? ' (' + payload.data.message + ')' : ''));
								manageBulkQueue('skip', { postId: currentId }).finally(function () {
									advanceAfterItem(currentId, index + 1);
								});
								return;
							}

							showDashNotice('"' + title + '": ' + ((payload && payload.data && payload.data.message) || 'Error'));
							manageBulkQueue('skip', { postId: currentId }).finally(function () {
								advanceAfterItem(currentId, index + 1);
							});
						})
						.catch(function () {
							showDashNotice('"' + title + '": ' + (t.networkError || 'Network error.'));
							manageBulkQueue('skip', { postId: currentId }).finally(function () {
								advanceAfterItem(currentId, index + 1);
							});
						});
				}

				processNext(0, 0);
			}

			dashRoot.addEventListener('click', function (e) {
				var viewBtn = e.target.closest('.citegeo-row-view-btn');
				if (viewBtn) {
					var viewId = viewBtn.getAttribute('data-post-id');
					var row = document.getElementById('citegeo-row-' + viewId);
					var title = row ? row.getAttribute('data-post-title') : '';
					if (reportsMap[viewId]) {
						openFullscreenModal(reportsMap[viewId], title, { allowEditorActions: false });
					}
					return;
				}

				var rowAnalyzeBtn = e.target.closest('.citegeo-row-analyze-btn');
				if (rowAnalyzeBtn && config.isPro && !queueRunning) {
					var postId = rowAnalyzeBtn.getAttribute('data-post-id');
					var origText = rowAnalyzeBtn.textContent;
					rowAnalyzeBtn.disabled = true;
					rowAnalyzeBtn.textContent = t.analyzing || 'Analyzing...';
					showDashNotice('');

					runBulkPostAnalyze(postId, false)
						.then(function (resObj) {
							var payload = resObj ? resObj.payload : null;
							if (payload && payload.success && payload.data) {
								updateDashRowUI(postId, payload.data);
							} else {
								showDashNotice('#' + postId + ': ' + ((payload && payload.data && payload.data.message) || 'Failed.'));
							}
						})
						.catch(function () {
							showDashNotice('#' + postId + ': ' + (t.networkError || 'Network error.'));
						})
						.finally(function () {
							rowAnalyzeBtn.disabled = false;
							rowAnalyzeBtn.textContent = origText;
						});
				}
			});

			if (selectAll && config.isPro) {
				selectAll.addEventListener('change', function () {
					var checks = dashRoot.querySelectorAll('.citegeo-row-check');
					for (var i = 0; i < checks.length; i++) {
						checks[i].checked = selectAll.checked;
					}
				});
			}

			if (bulkBtn && config.isPro) {
				bulkBtn.addEventListener('click', function () {
					if (queueRunning) {
						return;
					}
					var checked = dashRoot.querySelectorAll('.citegeo-row-check:checked');
					if (!checked || checked.length === 0) {
						showDashNotice(t.selectOnePost || 'Please select at least one post.');
						return;
					}

					var ids = [];
					for (var i = 0; i < checked.length; i++) {
						var pid = checked[i].value;
						ids.push(pid);
						queuePostTitles[String(pid)] = getPostTitleForQueue(pid);
					}

					bulkBtn.disabled = true;
					showDashNotice('');

					manageBulkQueue('start', { postIds: ids })
						.then(function (res) {
							if (res && res.success) {
								config.activeBulkQueue = { total: ids.length, remaining: ids.slice() };
								startBulkQueueRunner(ids, ids.length, 0);
							} else {
								bulkBtn.disabled = false;
								showDashNotice((res && res.data && res.data.message) || (t.networkError || 'Failed to initialize bulk queue.'));
							}
						})
						.catch(function () {
							bulkBtn.disabled = false;
							showDashNotice(t.networkError || 'Network error.');
						});
				});
			}

			if (resumeBtn && config.isPro) {
				resumeBtn.addEventListener('click', function () {
					if (queueRunning || !config.activeBulkQueue || !Array.isArray(config.activeBulkQueue.remaining) || config.activeBulkQueue.remaining.length === 0) {
						return;
					}
					var remIds = config.activeBulkQueue.remaining.slice();
					var totalCount = Math.max(remIds.length, Number(config.activeBulkQueue.total || remIds.length));
					var doneCount = Math.max(0, totalCount - remIds.length);
					startBulkQueueRunner(remIds, totalCount, doneCount);
				});
			}

			if (discardBtn && config.isPro) {
				discardBtn.addEventListener('click', function () {
					if (queueRunning) {
						return;
					}
					discardBtn.disabled = true;
					if (resumeBtn) {
						resumeBtn.disabled = true;
					}
					discardBtn.textContent = t.discardingQueue || 'Discarding...';

					manageBulkQueue('discard')
						.then(function () {
							config.activeBulkQueue = null;
							updateResumeBannerUI(null);
						})
						.catch(function () {
							discardBtn.disabled = false;
							if (resumeBtn) {
								resumeBtn.disabled = !config.hasApiKey;
							}
							discardBtn.textContent = t.discardQueue || 'Discard';
							showDashNotice(t.networkError || 'Network error.');
						});
				});
			}

			if (stopBtn && config.isPro) {
				stopBtn.addEventListener('click', function () {
					stopRequested = true;
					stopBtn.disabled = true;
				});
			}
		}
	});
})();
