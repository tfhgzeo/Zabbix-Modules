(function(global) {
	"use strict";

	function init(containerId, sourceData) {
		const container = document.getElementById(containerId);
		if (!container) {
			return;
		}
		if (!global.d3 || typeof global.d3.sankey !== "function") {
			container.textContent = sourceData.labels.load_error;
			return;
		}

		const d3 = global.d3;
		const width = 1000;
		const height = Math.max(320, Math.min(560, sourceData.nodes.length * 28 + 80));
		const graph = {
			nodes: sourceData.nodes.map(function(node) { return Object.assign({}, node); }),
			links: sourceData.links.map(function(link) { return Object.assign({}, link); })
		};
		const serviceNames = Array.from(new Set(graph.links.map(function(link) { return link.service; })))
			.sort(function(a, b) { return a.localeCompare(b); });
		const serviceColor = function(name) {
			const normalizedName = String(name || "").trim().toLowerCase();
			let hash = 0;
			for (let index = 0; index < normalizedName.length; index++) {
				hash = (hash * 31 + normalizedName.charCodeAt(index)) | 0;
			}
			return "hsl(" + ((hash >>> 0) % 360) + ", 68%, 55%)";
		};
		const layout = d3.sankey()
			.nodeId(function(node) { return node.id; })
			.nodeAlign(d3.sankeyJustify)
			.nodeWidth(16)
			.nodePadding(18)
			.extent([[190, 42], [810, height - 28]]);

		try {
			layout(graph);
		}
		catch (error) {
			container.textContent = sourceData.labels.layout_error;
			return;
		}

		const svg = d3.select(container)
			.append("svg")
			.attr("viewBox", "0 0 " + width + " " + height)
			.attr("preserveAspectRatio", "xMidYMid meet")
			.attr("role", "img")
			.attr("aria-label", sourceData.labels.aria_label);

		svg.append("text")
			.attr("class", "fgt-relation-column-label")
			.attr("x", 190)
			.attr("y", 22)
			.text(sourceData.labels.source);
		svg.append("text")
			.attr("class", "fgt-relation-column-label")
			.attr("x", 810)
			.attr("y", 22)
			.attr("text-anchor", "end")
			.text(sourceData.labels.destination);

		const logPanel = d3.select(container)
			.append("section")
			.attr("class", "fgt-relation-log-panel")
			.style("display", "none");
		const logPanelHeader = logPanel.append("div").attr("class", "fgt-relation-log-panel-header");
		const logPanelTitle = logPanelHeader.append("h3");
		const logPanelCount = logPanelHeader.append("span").attr("class", "fgt-relation-log-count");
		const tableWrap = logPanel.append("div").attr("class", "fgt-relation-log-table-wrap");
		const logTable = tableWrap.append("table").attr("class", "list-table fgt-relation-log-table");
		const logTableHeaders = [
			sourceData.labels.time,
			sourceData.labels.action,
			sourceData.labels.source_column,
			sourceData.labels.destination_column,
			sourceData.labels.service_column,
			sourceData.labels.message
		];
		logTable.append("thead").append("tr")
			.selectAll("th")
			.data(logTableHeaders)
			.join("th")
			.text(function(label) { return label; });
		const logTableBody = logTable.append("tbody");
		const detailOverlay = document.getElementById("fgt-relation-detail-overlay");
		const detailClose = document.getElementById("fgt-relation-detail-close");
		const detailGroups = document.getElementById("fgt-relation-detail-groups");
		const detailFieldLabels = {
			date: "Date", time: "Time", eventtime: "Event timestamp", tz: "Timezone",
			devname: "Device", devid: "Serial number", vd: "VDOM", type: "Type", subtype: "Subtype", logid: "Log ID",
			user: "User", srcip: "Source IP", srcport: "Source port", srcintf: "Source interface", srccountry: "Source country",
			dstip: "Destination IP", dstport: "Destination port", hostname: "Hostname", url: "URL",
			dstintf: "Destination interface", dstcountry: "Destination country", action: "Action", service: "Service",
			policyname: "Policy", policyid: "Policy ID", proto: "Protocol", httpmethod: "HTTP method",
			reqtype: "Request type", direction: "Direction", level: "Severity", profile: "Profile", error: "Error",
			sessionid: "Session ID", duration: "Duration", sentbyte: "Bytes sent", rcvdbyte: "Bytes received",
			sentpkt: "Packets sent", rcvdpkt: "Packets received", msg: "Message", logdesc: "Log description"
		};
		const detailFieldGroups = [
			{title: "General", keys: ["date", "time", "devname", "devid", "vd", "logdesc", "type", "subtype", "logid"]},
			{title: "Source", keys: ["user", "srcip", "srcport", "srcintf", "srccountry"]},
			{title: "Destination", keys: ["dstip", "dstport", "hostname", "url", "dstintf", "dstcountry"]},
			{title: "Action and policy", keys: ["action", "service", "policyname", "policyid", "proto", "httpmethod", "reqtype", "direction"]},
			{title: "Security", keys: ["level", "profile", "error"]},
			{title: "Session and traffic", keys: ["sessionid", "duration", "sentbyte", "rcvdbyte", "sentpkt", "rcvdpkt"]}
		];

		function appendDetailSection(title, entries, collapsed) {
			if (!entries.length) return;
			const section = document.createElement("section");
			section.className = "fgt-relation-detail-section";
			const toggle = document.createElement("button");
			toggle.type = "button";
			toggle.className = "fgt-relation-detail-toggle";
			toggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
			const icon = document.createElement("span");
			icon.className = "fgt-log-group-icon";
			icon.textContent = collapsed ? "+" : "−";
			const heading = document.createElement("span");
			heading.textContent = title;
			toggle.append(icon, heading);
			const content = document.createElement("div");
			content.className = "fgt-relation-detail-content";
			content.hidden = collapsed;
			entries.forEach(function(entry) {
				const row = document.createElement("div");
				row.className = "fgt-relation-detail-pair";
				const key = document.createElement("span");
				key.className = "fgt-relation-detail-key";
				key.textContent = entry[0];
				const value = document.createElement("span");
				value.className = "fgt-relation-detail-value";
				value.textContent = String(entry[1]);
				row.append(key, value);
				content.append(row);
			});
			toggle.addEventListener("click", function() {
				const expanded = toggle.getAttribute("aria-expanded") === "true";
				toggle.setAttribute("aria-expanded", expanded ? "false" : "true");
				content.hidden = expanded;
				icon.textContent = expanded ? "+" : "−";
			});
			section.append(toggle, content);
			detailGroups.append(section);
		}

		function openLogDetail(record) {
			if (!detailOverlay || !detailGroups) return;
			const fields = record.fields || {};
			const used = new Set();
			detailGroups.replaceChildren();
			const general = {"Absolute date/time": record.time || ""};
			detailFieldGroups.forEach(function(group) {
				const entries = [];
				group.keys.forEach(function(key) {
					used.add(key);
					if (fields[key] !== undefined && fields[key] !== "") {
						entries.push([detailFieldLabels[key] || key, fields[key]]);
					}
				});
				if (group.title === "General" && general["Absolute date/time"] !== "") {
					entries.unshift(["Absolute date/time", general["Absolute date/time"]]);
				}
				appendDetailSection(group.title, entries, false);
			});
			const otherEntries = Object.entries(fields)
				.filter(function(entry) { return !used.has(entry[0]) && entry[1] !== ""; })
				.map(function(entry) { return [detailFieldLabels[entry[0]] || entry[0], entry[1]]; });
			appendDetailSection("Other attributes", otherEntries, false);
			if (record.body) {
				appendDetailSection("Complete log", [["Raw log", record.body]], true);
			}
			detailOverlay.hidden = false;
			if (detailClose) detailClose.focus();
		}

		function closeLogDetail() {
			if (detailOverlay) detailOverlay.hidden = true;
		}
		if (detailClose) detailClose.addEventListener("click", closeLogDetail);
		if (detailOverlay) {
			detailOverlay.addEventListener("click", function(event) {
				if (event.target === detailOverlay) closeLogDetail();
			});
		}
		document.addEventListener("keydown", function(event) {
			if (event.key === "Escape" && detailOverlay && !detailOverlay.hidden) closeLogDetail();
		});
		let selectedLinkId = null;

		function showRelatedLogs(link) {
			if (selectedLinkId === link.id && logPanel.style("display") !== "none") {
				logPanel.style("display", "none");
				selectedLinkId = null;
				return;
			}

			selectedLinkId = link.id;
			logPanelTitle.text(sourceData.labels.log_table_title + ": " +
				link.source.name + " → " + link.target.name);
			logPanelCount.text(sourceData.labels.log_count.replace("%1$s", link.logs.length.toLocaleString()));
			const rows = logTableBody.selectAll("tr")
				.data(link.logs)
				.join("tr");
			const columns = ["time", "action", "source", "destination", "service", "message"];
			rows.each(function(record) {
				const row = d3.select(this)
					.attr("class", "fgt-relation-log-row")
					.attr("tabindex", 0)
					.attr("aria-label", sourceData.labels.open_logs + ": " + record.time + " · " + record.action);
				row.selectAll("td")
					.data(columns.map(function(column) { return record[column] || "—"; }))
					.join("td")
					.text(function(value) { return value; });
				row.on("click", function() { openLogDetail(record); })
					.on("keydown", function(event) {
						if (event.key === "Enter" || event.key === " ") {
							event.preventDefault();
							openLogDetail(record);
						}
					});
			});
			logPanel.style("display", "block");
			logPanel.node().scrollIntoView({behavior: "smooth", block: "nearest"});
		}

		const links = svg.append("g")
			.attr("fill", "none")
			.selectAll("path")
			.data(graph.links)
			.join("path")
			.attr("class", "fgt-relation-edge")
			.attr("tabindex", 0)
			.attr("role", "button")
			.attr("aria-label", function(link) {
				return sourceData.labels.open_logs + ": " + link.source.name + " → " + link.target.name;
			})
			.attr("d", d3.sankeyLinkHorizontal())
			.attr("stroke", function(link) { return serviceColor(link.service); })
			.attr("stroke-width", function(link) { return Math.max(1, link.width); })
			.attr("stroke-dasharray", function(link) { return link.blocked > 0 ? "6 3" : null; })
			.attr("stroke-opacity", 0.42);

		links.append("title")
			.text(function(link) {
				return link.source.name + " → " + link.target.name + " · " +
					link.value.toLocaleString() + " " + sourceData.labels.logs +
					(link.blocked > 0 ? " · " + link.blocked.toLocaleString() + " " + sourceData.labels.blocked : "");
			});

		links.on("mouseenter", function(event, activeLink) {
			links.attr("stroke-opacity", function(link) { return link === activeLink ? 0.9 : 0.08; });
		}).on("mouseleave", function() {
			links.attr("stroke-opacity", 0.42);
		}).on("click", function(event, link) {
			showRelatedLogs(link);
		}).on("keydown", function(event, link) {
			if (event.key === "Enter" || event.key === " ") {
				event.preventDefault();
				showRelatedLogs(link);
			}
		});

		const nodes = svg.append("g")
			.selectAll("g")
			.data(graph.nodes)
			.join("g")
			.attr("class", function(node) { return "fgt-relation-node fgt-relation-node-" + node.kind; });

		nodes.append("rect")
			.attr("x", function(node) { return node.x0; })
			.attr("y", function(node) { return node.y0; })
			.attr("height", function(node) { return Math.max(4, node.y1 - node.y0); })
			.attr("width", function(node) { return node.x1 - node.x0; })
			.attr("fill", function(node) { return node.kind === "service" ? serviceColor(node.name) : null; });

		nodes.append("text")
			.attr("x", function(node) { return node.kind === "source" ? node.x0 - 9 : node.x1 + 9; })
			.attr("y", function(node) { return (node.y0 + node.y1) / 2; })
			.attr("dy", "0.35em")
			.attr("text-anchor", function(node) { return node.kind === "source" ? "end" : "start"; })
			.text(function(node) { return node.name + " · " + node.value.toLocaleString(); });

		nodes.append("title")
			.text(function(node) { return node.name + " · " + node.value.toLocaleString() + " " + sourceData.labels.logs; });

		const legendRoot = d3.select(container)
			.append("div")
			.attr("class", "fgt-relation-color-legends");
		const serviceLegend = legendRoot.append("div").attr("class", "fgt-relation-color-legend-group");
		serviceLegend.append("strong")
			.attr("class", "fgt-relation-color-legend-title")
			.text(sourceData.labels.service_legend);
		const serviceItems = serviceLegend.append("div")
			.attr("class", "fgt-relation-color-legend-items")
			.selectAll("span.fgt-relation-color-legend-item")
			.data(serviceNames)
			.join("span")
			.attr("class", "fgt-relation-color-legend-item");
		serviceItems.append("span")
			.attr("class", "fgt-relation-color-legend-swatch")
			.style("background-color", function(name) { return serviceColor(name); });
		serviceItems.append("span").text(function(name) { return name; });

	}

	global.FortiGateRelationMap = {init: init};
})(window);
